import json
import os
from datetime import datetime, timedelta
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
import pymysql

BASE_DIR = Path(__file__).resolve().parent
ARTIFACTS_DIR = BASE_DIR / "artifacts"

DB_HOST = os.getenv("DB_HOST", "127.0.0.1")
DB_PORT = int(os.getenv("DB_PORT", "3306"))
DB_DATABASE = os.getenv("DB_DATABASE", "okra_irrigation")
DB_USERNAME = os.getenv("DB_USERNAME", "root")
DB_PASSWORD = os.getenv("DB_PASSWORD", "")

DEVICE_ID = os.getenv("DEVICE_ID", "okra-tpst-01")
DEFAULT_HORIZON_MINUTES = int(os.getenv("HORIZON_MINUTES", "30"))
MODEL_VERSION = os.getenv("MODEL_VERSION", "rf_v1_okra")

ZONE_COLS = ["moisture_1", "moisture_2", "moisture_3", "moisture_4"]


def get_connection():
    return pymysql.connect(
        host=DB_HOST,
        port=DB_PORT,
        user=DB_USERNAME,
        password=DB_PASSWORD,
        database=DB_DATABASE,
        cursorclass=pymysql.cursors.DictCursor,
    )


def insert_prediction(row: dict):
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            sql = """
                INSERT INTO ml_predictions (
                    device_id, predicted_at, target_time,
                    soil_moisture, light_intensity, soil_ph, flow_rate_lpm,
                    predicted_water_liters, predicted_duration_sec,
                    fuzzy_duration_sec, fuzzy_output,
                    predicted_soil_moisture, moisture_drop_pct, horizon_minutes,
                    model_version, status, created_at, updated_at
                ) VALUES (
                    %s, %s, %s,
                    %s, %s, %s, %s,
                    %s, %s,
                    %s, %s,
                    %s, %s, %s,
                    %s, %s, %s, %s
                )
            """
            now_str = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            cur.execute(
                sql,
                (
                    row["device_id"],
                    row["predicted_at"],
                    row["target_time"],
                    row["soil_moisture"],
                    row["light_intensity"],
                    row["soil_ph"],
                    row["flow_rate_lpm"],
                    row["predicted_water_liters"],
                    row["predicted_duration_sec"],
                    row["fuzzy_duration_sec"],
                    row["fuzzy_output"],
                    row["predicted_soil_moisture"],
                    row["moisture_drop_pct"],
                    row["horizon_minutes"],
                    row["model_version"],
                    row["status"],
                    now_str,
                    now_str,
                ),
            )
        conn.commit()
    finally:
        conn.close()


def compute_zone_stats(row_series: pd.Series, fallback_moisture: float) -> tuple[float, float, float]:
    vals = []
    for col in ZONE_COLS:
        if col in row_series and pd.notna(row_series[col]):
            vals.append(float(row_series[col]))

    if not vals:
        return fallback_moisture, fallback_moisture, 0.0

    z_mean = round(sum(vals) / len(vals), 2)
    z_min = round(min(vals), 2)
    z_spread = round(max(vals) - min(vals), 2)
    return z_mean, z_min, z_spread


def main():
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT recorded_at,
                       moisture_1, moisture_2, moisture_3, moisture_4,
                       soil_moisture, light_intensity, soil_ph,
                       flow_rate_lpm, fuzzy_duration_sec, fuzzy_output
                FROM telemetry_readings
                WHERE device_id = %s
                ORDER BY recorded_at DESC, id DESC
                LIMIT 5
                """,
                (DEVICE_ID,),
            )
            tel_rows = cur.fetchall()

            cur.execute(
                """
                SELECT volume_liters, duration_sec
                FROM irrigation_logs
                WHERE device_id = %s
                ORDER BY COALESCE(ended_at, started_at) DESC, id DESC
                LIMIT 1
                """,
                (DEVICE_ID,),
            )
            irr_rows = cur.fetchall()
    finally:
        conn.close()

    if not tel_rows:
        print("[SKIP] Belum ada data telemetry_readings untuk device_id:", DEVICE_ID)
        return

    tel_df = pd.DataFrame(tel_rows).iloc[::-1].reset_index(drop=True)
    latest = tel_df.iloc[-1]

    soil_moisture = float(latest["soil_moisture"] or 0.0)
    light_intensity = float(latest["light_intensity"] or 0.0)
    soil_ph = float(latest["soil_ph"] if latest["soil_ph"] is not None else 6.5)
    flow_rate_lpm = float(latest["flow_rate_lpm"] or 0.0)
    fuzzy_duration_sec = int(latest["fuzzy_duration_sec"]) if latest["fuzzy_duration_sec"] is not None else None
    fuzzy_output = float(latest["fuzzy_output"]) if latest.get("fuzzy_output") is not None else None

    zone_mean, zone_min, zone_spread = compute_zone_stats(latest, soil_moisture)

    now_dt = datetime.now()
    predicted_at_str = now_dt.strftime("%Y-%m-%d %H:%M:%S")

    moisture_model_path = ARTIFACTS_DIR / "moisture_model.joblib"
    water_model_path = ARTIFACTS_DIR / "water_model.joblib"
    meta_path = ARTIFACTS_DIR / "metadata.json"

    if not (moisture_model_path.exists() and water_model_path.exists() and len(tel_df) >= 3):
        insert_prediction(
            {
                "device_id": DEVICE_ID,
                "predicted_at": predicted_at_str,
                "target_time": (now_dt + timedelta(minutes=DEFAULT_HORIZON_MINUTES)).strftime("%Y-%m-%d %H:%M:%S"),
                "soil_moisture": round(soil_moisture, 2),
                "light_intensity": round(light_intensity, 2),
                "soil_ph": round(soil_ph, 2),
                "flow_rate_lpm": round(flow_rate_lpm, 3),
                "predicted_water_liters": None,
                "predicted_duration_sec": None,
                "fuzzy_duration_sec": fuzzy_duration_sec,
                "fuzzy_output": round(fuzzy_output, 2) if fuzzy_output is not None else None,
                "predicted_soil_moisture": None,
                "moisture_drop_pct": None,
                "horizon_minutes": DEFAULT_HORIZON_MINUTES,
                "model_version": MODEL_VERSION,
                "status": "insufficient_data",
            }
        )
        print("[INFO] Status 'insufficient_data' disimpan ke ml_predictions (model/data historis belum siap).")
        return

    moisture_model = joblib.load(moisture_model_path)
    water_model = joblib.load(water_model_path)
    meta = json.loads(meta_path.read_text(encoding="utf-8")) if meta_path.exists() else {}

    horizon_minutes = int(meta.get("horizon_minutes", DEFAULT_HORIZON_MINUTES))
    sec_per_liter = float(meta.get("sec_per_liter", 10.9))
    version = str(meta.get("model_version", MODEL_VERSION))

    m_vals = pd.to_numeric(tel_df["soil_moisture"], errors="coerce").fillna(soil_moisture).tolist()
    lag_1 = float(m_vals[-2]) if len(m_vals) >= 2 else soil_moisture
    lag_2 = float(m_vals[-3]) if len(m_vals) >= 3 else lag_1
    diff_1 = soil_moisture - lag_1
    hour = now_dt.hour
    fuzzy_out_feature = fuzzy_output if fuzzy_output is not None else 0.0

    moisture_feature_map = {
        "soil_moisture": soil_moisture,
        "moisture_mean_zones": zone_mean,
        "moisture_min_zones": zone_min,
        "moisture_spread_zones": zone_spread,
        "moisture_lag_1": lag_1,
        "moisture_lag_2": lag_2,
        "moisture_diff_1": diff_1,
        "light_intensity": light_intensity,
        "soil_ph": soil_ph,
        "flow_rate_lpm": flow_rate_lpm,
        "fuzzy_output": fuzzy_out_feature,
        "hour": hour,
    }
    expected_m_cols = getattr(moisture_model, "feature_names_in_", list(moisture_feature_map.keys()))
    X_moisture = pd.DataFrame([{col: moisture_feature_map.get(col, 0.0) for col in expected_m_cols}])

    pred_moisture = float(np.clip(moisture_model.predict(X_moisture)[0], 0.0, 100.0))
    moisture_drop_pct = round(soil_moisture - pred_moisture, 2)

    last_irr = irr_rows[0] if irr_rows else {}
    prev_vol = float(last_irr.get("volume_liters") or 2.5)
    prev_dur = float(last_irr.get("duration_sec") or 25.0)

    water_feature_map = {
        "soil_moisture": soil_moisture,
        "moisture_mean_zones": zone_mean,
        "moisture_min_zones": zone_min,
        "light_intensity": light_intensity,
        "soil_ph": soil_ph,
        "fuzzy_output": fuzzy_out_feature,
        "hour": hour,
        "prev_volume_lag_1": prev_vol,
        "prev_duration_lag_1": prev_dur,
    }
    expected_w_cols = getattr(water_model, "feature_names_in_", list(water_feature_map.keys()))
    X_water = pd.DataFrame([{col: water_feature_map.get(col, 0.0) for col in expected_w_cols}])

    pred_water_liters = max(0.0, round(float(water_model.predict(X_water)[0]), 3))
    pred_duration_sec = max(0, int(round(pred_water_liters * sec_per_liter)))

    insert_prediction(
        {
            "device_id": DEVICE_ID,
            "predicted_at": predicted_at_str,
            "target_time": (now_dt + timedelta(minutes=horizon_minutes)).strftime("%Y-%m-%d %H:%M:%S"),
            "soil_moisture": round(soil_moisture, 2),
            "light_intensity": round(light_intensity, 2),
            "soil_ph": round(soil_ph, 2),
            "flow_rate_lpm": round(flow_rate_lpm, 3),
            "predicted_water_liters": pred_water_liters,
            "predicted_duration_sec": pred_duration_sec,
            "fuzzy_duration_sec": fuzzy_duration_sec,
            "fuzzy_output": round(fuzzy_output, 2) if fuzzy_output is not None else None,
            "predicted_soil_moisture": round(pred_moisture, 2),
            "moisture_drop_pct": moisture_drop_pct,
            "horizon_minutes": horizon_minutes,
            "model_version": version,
            "status": "ready",
        }
    )
    print(
        f"[OK] Prediksi tersimpan: air={pred_water_liters} L ({pred_duration_sec} dtk), "
        f"kelembapan_pred={pred_moisture:.2f}% (drop={moisture_drop_pct:.2f}%)"
    )


if __name__ == "__main__":
    main()