import json
import os
from pathlib import Path
from typing import Tuple

import joblib
import numpy as np
import pandas as pd
import pymysql
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error, root_mean_squared_error

BASE_DIR = Path(__file__).resolve().parent
ARTIFACTS_DIR = BASE_DIR / "artifacts"

DB_HOST = os.getenv("DB_HOST", "127.0.0.1")
DB_PORT = int(os.getenv("DB_PORT", "3306"))
DB_DATABASE = os.getenv("DB_DATABASE", "okra_irrigation")
DB_USERNAME = os.getenv("DB_USERNAME", "root")
DB_PASSWORD = os.getenv("DB_PASSWORD", "")

DEVICE_ID = os.getenv("DEVICE_ID", "okra-tpst-01")
HORIZON_MINUTES = int(os.getenv("HORIZON_MINUTES", "30"))
MIN_SAMPLES = int(os.getenv("MIN_SAMPLES_REQUIRED", "20"))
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


def load_data(device_id: str) -> Tuple[pd.DataFrame, pd.DataFrame]:
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT id, device_id, recorded_at,
                       moisture_1, moisture_2, moisture_3, moisture_4,
                       soil_moisture, light_intensity, soil_ph,
                       flow_rate_lpm, total_volume_l,
                       fuzzy_duration_sec, fuzzy_output
                FROM telemetry_readings
                WHERE device_id = %s
                ORDER BY recorded_at ASC, id ASC
                """,
                (device_id,),
            )
            telemetry = pd.DataFrame(cur.fetchall())

            cur.execute(
                """
                SELECT id, device_id, started_at, ended_at, duration_sec,
                       volume_liters, soil_moisture_start, light_intensity_start
                FROM irrigation_logs
                WHERE device_id = %s
                ORDER BY COALESCE(ended_at, started_at) ASC, id ASC
                """,
                (device_id,),
            )
            irrigation = pd.DataFrame(cur.fetchall())
    finally:
        conn.close()

    return telemetry, irrigation


def enrich_zone_features(df: pd.DataFrame) -> pd.DataFrame:
    out = df.copy()
    for col in ZONE_COLS:
        if col not in out.columns:
            out[col] = np.nan
        out[col] = pd.to_numeric(out[col], errors="coerce")

    zone_vals = out[ZONE_COLS].to_numpy(dtype=float)
    has_any_zone = ~np.isnan(zone_vals).all(axis=1)

    zone_mean = np.where(has_any_zone, np.nanmean(zone_vals, axis=1), out["soil_moisture"])
    zone_min = np.where(has_any_zone, np.nanmin(zone_vals, axis=1), out["soil_moisture"])
    zone_max = np.where(has_any_zone, np.nanmax(zone_vals, axis=1), out["soil_moisture"])

    out["moisture_mean_zones"] = pd.Series(zone_mean, index=out.index).fillna(out["soil_moisture"])
    out["moisture_min_zones"] = pd.Series(zone_min, index=out.index).fillna(out["soil_moisture"])
    out["moisture_spread_zones"] = (
        pd.Series(zone_max - zone_min, index=out.index).fillna(0.0).clip(lower=0.0)
    )
    return out


def build_moisture_dataset(telemetry: pd.DataFrame, horizon_minutes: int) -> pd.DataFrame:
    df = telemetry.copy()
    if df.empty:
        return pd.DataFrame()

    df["recorded_at"] = pd.to_datetime(df["recorded_at"])
    df = df.sort_values("recorded_at").reset_index(drop=True)

    for col in ["soil_moisture", "light_intensity", "soil_ph", "flow_rate_lpm", "fuzzy_output"]:
        if col not in df.columns:
            df[col] = np.nan
        df[col] = pd.to_numeric(df[col], errors="coerce")

    df = df.dropna(subset=["soil_moisture", "light_intensity"]).reset_index(drop=True)
    df["soil_ph"] = df["soil_ph"].fillna(6.5)
    df["flow_rate_lpm"] = df["flow_rate_lpm"].fillna(0.0)
    df["fuzzy_output"] = df["fuzzy_output"].fillna(0.0)
    df = enrich_zone_features(df)

    df["hour"] = df["recorded_at"].dt.hour
    df["moisture_lag_1"] = df["soil_moisture"].shift(1)
    df["moisture_lag_2"] = df["soil_moisture"].shift(2)
    df["moisture_diff_1"] = df["soil_moisture"] - df["moisture_lag_1"]

    target_times = df["recorded_at"] + pd.Timedelta(minutes=horizon_minutes)
    future_df = pd.DataFrame({
        "future_time": df["recorded_at"],
        "future_moisture": df["soil_moisture"],
    })
    current_df = pd.DataFrame({
        "query_time": target_times,
        "idx": df.index,
    }).sort_values("query_time")

    merged = pd.merge_asof(
        current_df,
        future_df.sort_values("future_time"),
        left_on="query_time",
        right_on="future_time",
        direction="nearest",
        tolerance=pd.Timedelta(minutes=max(10, horizon_minutes // 2)),
    ).sort_values("idx")

    df["target_moisture"] = merged["future_moisture"].values
    df["target_drop_pct"] = df["soil_moisture"] - df["target_moisture"]

    features = [
        "soil_moisture",
        "moisture_mean_zones",
        "moisture_min_zones",
        "moisture_spread_zones",
        "moisture_lag_1",
        "moisture_lag_2",
        "moisture_diff_1",
        "light_intensity",
        "soil_ph",
        "flow_rate_lpm",
        "fuzzy_output",
        "hour",
    ]
    clean = df.dropna(subset=features + ["target_moisture"]).copy()
    return clean


def build_water_dataset(telemetry: pd.DataFrame, irrigation: pd.DataFrame) -> pd.DataFrame:
    if irrigation.empty or telemetry.empty:
        return pd.DataFrame()

    irr = irrigation.copy()
    tel = telemetry.copy()

    irr["event_time"] = pd.to_datetime(irr["ended_at"].fillna(irr["started_at"]))
    irr["volume_liters"] = pd.to_numeric(irr["volume_liters"], errors="coerce")
    irr["duration_sec"] = pd.to_numeric(irr["duration_sec"], errors="coerce").fillna(0)
    irr = irr.dropna(subset=["event_time", "volume_liters"]).sort_values("event_time")

    tel["recorded_at"] = pd.to_datetime(tel["recorded_at"])
    tel["soil_moisture"] = pd.to_numeric(tel["soil_moisture"], errors="coerce")
    tel["light_intensity"] = pd.to_numeric(tel["light_intensity"], errors="coerce")
    tel["soil_ph"] = pd.to_numeric(tel["soil_ph"], errors="coerce").fillna(6.5)
    tel["fuzzy_output"] = pd.to_numeric(tel.get("fuzzy_output"), errors="coerce").fillna(0.0)
    tel = tel.dropna(subset=["recorded_at", "soil_moisture", "light_intensity"]).sort_values("recorded_at")
    tel = enrich_zone_features(tel)

    joined = pd.merge_asof(
        irr,
        tel[[
            "recorded_at",
            "soil_moisture",
            "moisture_mean_zones",
            "moisture_min_zones",
            "light_intensity",
            "soil_ph",
            "fuzzy_output",
        ]],
        left_on="event_time",
        right_on="recorded_at",
        direction="backward",
        tolerance=pd.Timedelta(minutes=30),
    )

    joined["soil_moisture"] = pd.to_numeric(joined["soil_moisture_start"], errors="coerce").fillna(
        joined["soil_moisture"]
    )
    joined["moisture_mean_zones"] = pd.to_numeric(joined["moisture_mean_zones"], errors="coerce").fillna(
        joined["soil_moisture"]
    )
    joined["moisture_min_zones"] = pd.to_numeric(joined["moisture_min_zones"], errors="coerce").fillna(
        joined["soil_moisture"]
    )
    joined["light_intensity"] = pd.to_numeric(joined["light_intensity_start"], errors="coerce").fillna(
        joined["light_intensity"]
    )
    joined["fuzzy_output"] = pd.to_numeric(joined["fuzzy_output"], errors="coerce").fillna(0.0)
    joined["hour"] = joined["event_time"].dt.hour
    joined["prev_volume_lag_1"] = joined["volume_liters"].shift(1)
    joined["prev_duration_lag_1"] = joined["duration_sec"].shift(1)

    features = [
        "soil_moisture",
        "moisture_mean_zones",
        "moisture_min_zones",
        "light_intensity",
        "soil_ph",
        "fuzzy_output",
        "hour",
        "prev_volume_lag_1",
        "prev_duration_lag_1",
    ]
    clean = joined.dropna(subset=features + ["volume_liters"]).copy()
    return clean


def train_regressor(df: pd.DataFrame, features: list, target_col: str):
    split_idx = max(1, int(len(df) * 0.8))
    train_df = df.iloc[:split_idx]
    test_df = df.iloc[split_idx:]

    model = RandomForestRegressor(
        n_estimators=100,
        max_depth=8,
        random_state=42,
        n_jobs=-1,
    )
    model.fit(train_df[features], train_df[target_col])

    metrics = {"samples": int(len(df)), "train_samples": int(len(train_df)), "test_samples": int(len(test_df))}
    if len(test_df) > 0:
        preds = model.predict(test_df[features])
        metrics["mae"] = round(float(mean_absolute_error(test_df[target_col], preds)), 4)
        metrics["rmse"] = round(float(root_mean_squared_error(test_df[target_col], preds)), 4)

    return model, metrics


def main():
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    telemetry, irrigation = load_data(DEVICE_ID)

    moisture_df = build_moisture_dataset(telemetry, HORIZON_MINUTES)
    water_df = build_water_dataset(telemetry, irrigation)

    if len(moisture_df) < MIN_SAMPLES or len(water_df) < max(5, MIN_SAMPLES // 2):
        print(
            f"[INFO] Data historis belum mencukupi untuk pelatihan penuh "
            f"(moisture_rows={len(moisture_df)}, water_rows={len(water_df)}, min={MIN_SAMPLES}). "
            f"Tambahkan lebih banyak data telemetri & log irigasi terlebih dahulu."
        )
        return

    moisture_features = [
        "soil_moisture",
        "moisture_mean_zones",
        "moisture_min_zones",
        "moisture_spread_zones",
        "moisture_lag_1",
        "moisture_lag_2",
        "moisture_diff_1",
        "light_intensity",
        "soil_ph",
        "flow_rate_lpm",
        "fuzzy_output",
        "hour",
    ]
    water_features = [
        "soil_moisture",
        "moisture_mean_zones",
        "moisture_min_zones",
        "light_intensity",
        "soil_ph",
        "fuzzy_output",
        "hour",
        "prev_volume_lag_1",
        "prev_duration_lag_1",
    ]

    moisture_model, moisture_metrics = train_regressor(moisture_df, moisture_features, "target_moisture")
    water_model, water_metrics = train_regressor(water_df, water_features, "volume_liters")

    valid_vol = irrigation[pd.to_numeric(irrigation["volume_liters"], errors="coerce") > 0]
    if not valid_vol.empty:
        sec_per_liter = float(
            (pd.to_numeric(valid_vol["duration_sec"], errors="coerce") / pd.to_numeric(valid_vol["volume_liters"], errors="coerce")).median()
        )
    else:
        sec_per_liter = 10.9

    joblib.dump(moisture_model, ARTIFACTS_DIR / "moisture_model.joblib")
    joblib.dump(water_model, ARTIFACTS_DIR / "water_model.joblib")

    meta = {
        "model_version": MODEL_VERSION,
        "device_id": DEVICE_ID,
        "horizon_minutes": HORIZON_MINUTES,
        "sec_per_liter": round(sec_per_liter, 4),
        "moisture_features": moisture_features,
        "water_features": water_features,
        "moisture_metrics": moisture_metrics,
        "water_metrics": water_metrics,
    }
    (ARTIFACTS_DIR / "metadata.json").write_text(json.dumps(meta, indent=2), encoding="utf-8")
    print("[OK] Model berhasil dilatih dan disimpan ke ml-service/artifacts/")
    print(json.dumps(meta, indent=2))


if __name__ == "__main__":
    main()