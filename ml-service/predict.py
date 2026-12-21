import json
import math
import os
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any, Dict, List, Optional, Set, Tuple

import joblib
import numpy as np
import pandas as pd
import pymysql

from train import (
    ARTIFACTS_DIR,
    BASE_DIR,
    DEVICE_ID,
    DRY_THRESHOLD_PCT,
    GRID_MINUTES,
    HORIZON_MINUTES,
    LAG_15_STEPS,
    LAG_30_STEPS,
    LOCAL_TZ,
    MIN_ZONE_SAMPLES,
    MODEL_VERSION,
    PAST_60_STEPS,
    build_zone_dataset,
    get_connection,
    get_table_columns,
    prepare_grid,
    zone_feature_columns,
)

MAX_STALE_MINUTES = int(os.getenv("MAX_STALE_MINUTES", "15"))
LOOKBACK_HOURS = int(os.getenv("PREDICT_LOOKBACK_HOURS", "6"))


def now_local() -> datetime:
    return datetime.now(LOCAL_TZ)


def fmt_dt(dt: datetime) -> str:
    return dt.strftime("%Y-%m-%d %H:%M:%S")


def format_eta(minutes: int) -> str:
    if minutes <= 0:
        return "Sudah Kering (≤ 45%)"
    if minutes > 1440:
        return "Stabil (> 24 jam)"
    hours = minutes // 60
    rem = minutes % 60
    if hours > 0 and rem > 0:
        return f"~{hours} jam {rem} mnt"
    if hours > 0:
        return f"~{hours} jam"
    return f"~{rem} mnt"


def load_recent_telemetry(device_id: str, hours: int) -> Tuple[pd.DataFrame, int]:
    conn = get_connection()
    try:
        cols = get_table_columns(conn, "telemetry_readings")
        wanted = [
            "id",
            "recorded_at",
            "moisture_1",
            "moisture_2",
            "moisture_3",
            "moisture_4",
            "soil_moisture",
            "light_intensity",
            "bh1750_ok",
            "soil_ph",
            "ph_ok",
            "flow_rate_lpm",
            "pump_on",
            "pump_pwm",
            "control_mode",
            "fuzzy_output",
            "zones_json",
        ]
        selected = [c for c in wanted if c in cols]
        with conn.cursor() as cur:
            cur.execute("SELECT COUNT(*) AS cnt FROM telemetry_readings WHERE device_id = %s", (device_id,))
            total_rows = int((cur.fetchone() or {}).get("cnt", 0))

            since_str = fmt_dt(now_local() - timedelta(hours=hours))
            sql = (
                f"SELECT {', '.join(selected)} FROM telemetry_readings "
                "WHERE device_id = %s AND recorded_at >= %s "
                "ORDER BY recorded_at ASC, id ASC"
            )
            cur.execute(sql, (device_id, since_str))
            rows = cur.fetchall()

            # Jika semua data lebih tua dari lookback, ambil baris terbaru untuk deteksi stale_data
            if not rows and total_rows > 0:
                sql_latest = (
                    f"SELECT {', '.join(selected)} FROM telemetry_readings "
                    "WHERE device_id = %s ORDER BY recorded_at DESC, id DESC LIMIT 1"
                )
                cur.execute(sql_latest, (device_id,))
                rows = cur.fetchall()
    finally:
        conn.close()

    return pd.DataFrame(rows), total_rows


def load_metadata() -> Dict[str, Any]:
    meta_path = ARTIFACTS_DIR / "metadata.json"
    if not meta_path.exists():
        return {}
    try:
        return json.loads(meta_path.read_text(encoding="utf-8"))
    except Exception:
        return {}


def compute_progress_snapshot(
    meta: Dict[str, Any],
    total_rows: int,
    recent_grid: pd.DataFrame,
    horizon_min: int,
    dry_threshold: float,
    min_required: int,
) -> Dict[str, Any]:
    stored_prog = meta.get("training_progress") if isinstance(meta.get("training_progress"), dict) else {}
    stored_zones = stored_prog.get("zones") if isinstance(stored_prog.get("zones"), dict) else {}

    zones_prog: Dict[str, Any] = {}
    for z in (1, 2, 3, 4):
        z_str = str(z)
        z_stored = stored_zones.get(z_str) if isinstance(stored_zones.get(z_str), dict) else {}
        z_meta = (meta.get("zones") or {}).get(z_str, {}) if isinstance(meta.get("zones"), dict) else {}
        model_file = z_meta.get("model_file")
        model_ready = bool(z_meta.get("model_ready") and model_file and (ARTIFACTS_DIR / model_file).exists())

        ready_win = int(z_stored.get("ready_windows", 0))
        nat_win = int(z_stored.get("natural_windows", 0))
        irr_win = int(z_stored.get("irrigated_windows", 0))
        z_min_req = int(z_stored.get("min_required", min_required))

        # Bila metadata belum pernah dibuat atau masih 0, hitung perkiraan ringan dari grid terbaru
        if not stored_prog and not recent_grid.empty:
            ds_tmp = build_zone_dataset(recent_grid, z)
            ready_win = int(len(ds_tmp))
            nat_win = int((ds_tmp["valve_duty_future_60m"] <= 0.001).sum()) if not ds_tmp.empty else 0
            irr_win = int((ds_tmp["valve_duty_future_60m"] > 0.001).sum()) if not ds_tmp.empty else 0

        pct = min(100, int(round((ready_win / max(1, z_min_req)) * 100)))
        zones_prog[z_str] = {
            "ready_windows": ready_win,
            "natural_windows": nat_win,
            "irrigated_windows": irr_win,
            "min_required": z_min_req,
            "pct": pct,
            "model_ready": model_ready,
        }

    return {
        "grid_minutes": int(stored_prog.get("grid_minutes", GRID_MINUTES)),
        "horizon_minutes": horizon_min,
        "dry_threshold_pct": dry_threshold,
        "min_zone_samples": min_required,
        "total_telemetry_rows": total_rows,
        "total_grid_bins": int(stored_prog.get("total_grid_bins", len(recent_grid))),
        "first_recorded_at": stored_prog.get("first_recorded_at") or (str(recent_grid.index.min()) if not recent_grid.empty else None),
        "last_recorded_at": stored_prog.get("last_recorded_at") or (str(recent_grid.index.max()) if not recent_grid.empty else None),
        "last_trained_at": stored_prog.get("last_trained_at") or meta.get("last_trained_at"),
        "zones": zones_prog,
    }


def insert_prediction(row: Dict[str, Any]) -> None:
    conn = get_connection()
    try:
        cols_info: Dict[str, str] = {}
        with conn.cursor() as cur:
            cur.execute("SHOW COLUMNS FROM `ml_predictions`")
            for c in cur.fetchall():
                cols_info[str(c["Field"])] = str(c["Null"])

        # Daftar kolom yang akan ditulis (hanya bila tersedia di skema DB)
        payload_cols = [
            "device_id",
            "predicted_at",
            "target_time",
            "soil_moisture",
            "light_intensity",
            "soil_ph",
            "flow_rate_lpm",
            "predicted_water_liters",
            "predicted_duration_sec",
            "fuzzy_duration_sec",
            "fuzzy_output",
            "predicted_soil_moisture",
            "moisture_drop_pct",
            "horizon_minutes",
            "dry_threshold_pct",
            "zones_prediction_json",
            "training_progress_json",
            "metrics_json",
            "model_version",
            "status",
            "status_note",
            "created_at",
            "updated_at",
        ]
        use_cols = [c for c in payload_cols if c in cols_info]

        # Peringatan eksplisit jika kolom sensor lama masih NOT NULL dan nilainya None
        values = []
        for col in use_cols:
            val = row.get(col)
            if val is None and cols_info.get(col) == "NO":
                print(
                    f"[WARN] Kolom ml_predictions.{col} masih NOT NULL di DB, "
                    "jalankan ALTER TABLE agar sensor ERR tidak gagal disimpan."
                )
            values.append(val)

        placeholders = ", ".join(["%s"] * len(use_cols))
        col_list = ", ".join([f"`{c}`" for c in use_cols])
        sql = f"INSERT INTO `ml_predictions` ({col_list}) VALUES ({placeholders})"

        with conn.cursor() as cur:
            cur.execute(sql, tuple(values))
        conn.commit()
    finally:
        conn.close()


def extract_latest_zone_reading(latest_row: pd.Series, zone_id: int) -> Tuple[Optional[bool], Optional[float]]:
    raw_val = latest_row.get(f"moisture_{zone_id}")
    val = float(raw_val) if pd.notna(raw_val) else None

    z_json = latest_row.get("zones_json")
    if isinstance(z_json, (str, bytes)):
        try:
            z_json = json.loads(z_json)
        except Exception:
            z_json = None

    ok_flag: Optional[bool] = None
    if isinstance(z_json, list):
        for item in z_json:
            if isinstance(item, dict) and str(item.get("id")) == str(zone_id):
                if "ok" in item:
                    ok_flag = bool(item["ok"])
                break

    if ok_flag is False:
        return False, None
    if val is None or not (0.0 <= val <= 100.0):
        return False, None
    return True, round(val, 1)


def main() -> None:
    raw_df, total_rows = load_recent_telemetry(DEVICE_ID, LOOKBACK_HOURS)
    if raw_df.empty:
        print(f"[SKIP] Belum ada data telemetry_readings untuk device_id: {DEVICE_ID}")
        return

    meta = load_metadata()
    horizon_min = int(meta.get("horizon_minutes", HORIZON_MINUTES))
    dry_threshold = float(meta.get("dry_threshold_pct", DRY_THRESHOLD_PCT))
    min_required = int(meta.get("min_zone_samples", MIN_ZONE_SAMPLES))
    version = str(meta.get("model_version", MODEL_VERSION))

    now_dt = now_local()
    latest = raw_df.iloc[-1]
    latest_ts_naive = pd.to_datetime(latest["recorded_at"])
    latest_dt = latest_ts_naive.to_pydatetime().replace(tzinfo=LOCAL_TZ)
    age_sec = max(0.0, (now_dt - latest_dt).total_seconds())
    age_min = int(round(age_sec / 60.0))

    grid = prepare_grid(raw_df)
    progress = compute_progress_snapshot(meta, total_rows, grid, horizon_min, dry_threshold, min_required)

    # Baca nilai lingkungan terbaru dengan menjaga filter sensor error (tanpa 0.0 / 6.5 palsu)
    soil_moisture_raw = latest.get("soil_moisture")
    soil_moisture = round(float(soil_moisture_raw), 2) if pd.notna(soil_moisture_raw) else None

    bh_ok = latest.get("bh1750_ok")
    light_raw = latest.get("light_intensity")
    if bh_ok in (0, False) or pd.isna(light_raw) or float(light_raw) < 0.0:
        light_intensity = None
    else:
        light_intensity = round(float(light_raw), 2)

    ph_ok = latest.get("ph_ok")
    ph_raw = latest.get("soil_ph")
    if ph_ok in (0, False) or pd.isna(ph_raw) or not (0.0 <= float(ph_raw) <= 14.0):
        soil_ph = None
    else:
        soil_ph = round(float(ph_raw), 2)

    flow_raw = latest.get("flow_rate_lpm")
    flow_rate_lpm = round(max(0.0, float(flow_raw)), 3) if pd.notna(flow_raw) else 0.0

    raw_mode = str(latest.get("control_mode") or "").upper()
    fuzzy_raw = latest.get("fuzzy_output")
    fuzzy_output = (
        round(float(fuzzy_raw), 2)
        if raw_mode.startswith("AUTO") and pd.notna(fuzzy_raw)
        else None
    )

    is_stale = age_sec > (MAX_STALE_MINUTES * 60.0)
    zone_results: List[Dict[str, Any]] = []
    ready_preds: List[float] = []
    ready_drops: List[float] = []
    all_sensor_err = True

    meta_zones = meta.get("zones") if isinstance(meta.get("zones"), dict) else {}
    last_idx = grid.index[-1] if not grid.empty else None
    hour_float = now_dt.hour + (now_dt.minute / 60.0)

    for z in (1, 2, 3, 4):
        z_str = str(z)
        z_ok, m_curr = extract_latest_zone_reading(latest, z)
        z_prog = progress["zones"].get(z_str, {})
        z_meta = meta_zones.get(z_str, {}) if isinstance(meta_zones.get(z_str), dict) else {}
        z_metrics = z_meta.get("metrics") if isinstance(z_meta.get("metrics"), dict) else {}

        if z_ok:
            all_sensor_err = False

        entry: Dict[str, Any] = {
            "id": z,
            "status": "insufficient_data",
            "current_moisture": m_curr,
            "predicted_moisture": None,
            "drop_pct": None,
            "rate_per_hour": None,
            "eta_status": "unavailable",
            "eta_minutes": None,
            "eta_label": "-",
            "lag_fallback": False,
            "metrics": {
                "samples": z_metrics.get("samples", z_prog.get("ready_windows", 0)),
                "test_samples": z_metrics.get("test_samples"),
                "mae": z_metrics.get("mae"),
                "rmse": z_metrics.get("rmse"),
                "r2": z_metrics.get("r2"),
                "baseline_zero_mae": z_metrics.get("baseline_zero_mae"),
                "beats_zero_baseline": z_metrics.get("beats_zero_baseline"),
            },
            "progress": z_prog,
        }

        if is_stale:
            entry["status"] = "stale_data"
            zone_results.append(entry)
            continue

        if not z_ok or m_curr is None:
            entry["status"] = "sensor_err"
            zone_results.append(entry)
            continue

        model_file = z_meta.get("model_file")
        model_path = (ARTIFACTS_DIR / model_file) if model_file else None
        if not (z_meta.get("model_ready") and model_path and model_path.exists()):
            entry["status"] = "insufficient_data"
            zone_results.append(entry)
            continue

        model = joblib.load(model_path)
        m_col = f"moisture_{z}"
        v_col = f"valve_{z}"
        e_col = f"eff_pwm_{z}"
        ph_median = float(z_metrics.get("ph_median", 6.5))

        lag_fallback = False
        if last_idx is not None and not grid.empty:
            m_series = grid[m_col].ffill(limit=1)
            lag15_val = m_series.shift(LAG_15_STEPS).iloc[-1] if len(grid) > LAG_15_STEPS else np.nan
            lag30_val = m_series.shift(LAG_30_STEPS).iloc[-1] if len(grid) > LAG_30_STEPS else np.nan

            if pd.isna(lag15_val):
                lag15 = m_curr
                lag_fallback = True
            else:
                lag15 = float(lag15_val)

            if pd.isna(lag30_val):
                lag30 = lag15
                lag_fallback = True
            else:
                lag30 = float(lag30_val)

            light_src = grid["light_intensity"].ffill(limit=2)
            light_past_val = light_src.rolling(PAST_60_STEPS, min_periods=1).mean().iloc[-1]
            valve_past = float(grid[v_col].fillna(0.0).rolling(LAG_30_STEPS, min_periods=1).mean().iloc[-1])
            eff_pwm_past = float(grid[e_col].fillna(0.0).rolling(LAG_30_STEPS, min_periods=1).mean().iloc[-1])
            flow_past = float((grid["flow_rate_lpm"].fillna(0.0) * grid[v_col].fillna(0.0)).rolling(LAG_30_STEPS, min_periods=1).mean().iloc[-1])
        else:
            lag15 = m_curr
            lag30 = m_curr
            lag_fallback = True
            light_past_val = light_intensity if light_intensity is not None else np.nan
            valve_past = 0.0
            eff_pwm_past = 0.0
            flow_past = 0.0

        light_curr = light_intensity if light_intensity is not None else (float(light_past_val) if pd.notna(light_past_val) else 0.0)
        light_mean_60 = float(light_past_val) if pd.notna(light_past_val) else light_curr
        ph_feat = soil_ph if soil_ph is not None else ph_median

        # Skenario kontrafaktual pengeringan alami: tanpa penyiraman 60 mnt ke depan
        feat_map = {
            "m_curr": m_curr,
            "m_lag_15m": lag15,
            "m_lag_30m": lag30,
            "m_slope_15m": m_curr - lag15,
            "m_slope_30m": m_curr - lag30,
            "light_curr": light_curr,
            "light_mean_60m_past": light_mean_60,
            "light_x_moisture": (light_curr * m_curr) / 1000.0,
            "soil_ph": ph_feat,
            "hour_sin": math.sin(2.0 * math.pi * hour_float / 24.0),
            "hour_cos": math.cos(2.0 * math.pi * hour_float / 24.0),
            "valve_duty_past_30m": valve_past,
            "eff_pwm_past_30m": eff_pwm_past,
            "flow_past_30m": flow_past,
            "valve_duty_future_60m": 0.0,
            "eff_pwm_future_60m": 0.0,
        }
        expected_cols = z_meta.get("features") or list(getattr(model, "feature_names_in_", zone_feature_columns()))
        X_zone = pd.DataFrame([{col: float(feat_map.get(col, 0.0)) for col in expected_cols}])

        drop_hat = float(model.predict(X_zone)[0])
        pred_m = float(np.clip(m_curr - drop_hat, 0.0, 100.0))
        actual_drop = round(m_curr - pred_m, 2)
        rate_per_hour = round(actual_drop * (60.0 / max(1, horizon_min)), 2)

        if m_curr <= dry_threshold:
            eta_status = "already_dry"
            eta_minutes = 0
            eta_label = f"Sudah Kering (≤ {dry_threshold:.0f}%)"
        elif rate_per_hour >= 0.05:
            eta_minutes = int(round(((m_curr - dry_threshold) / rate_per_hour) * 60.0))
            eta_status = "countdown"
            eta_label = format_eta(eta_minutes)
        else:
            eta_status = "stable"
            eta_minutes = None
            eta_label = "Stabil / Naik"

        entry.update(
            {
                "status": "ready",
                "predicted_moisture": round(pred_m, 2),
                "drop_pct": actual_drop,
                "rate_per_hour": rate_per_hour,
                "eta_status": eta_status,
                "eta_minutes": eta_minutes,
                "eta_label": eta_label,
                "lag_fallback": lag_fallback,
            }
        )
        zone_results.append(entry)
        ready_preds.append(pred_m)
        ready_drops.append(actual_drop)

    if is_stale:
        overall_status = "stale_data"
        status_note = f"Data ESP32 terakhir berumur {age_min} mnt (batas {MAX_STALE_MINUTES} mnt). Prediksi dijeda."
    elif ready_preds:
        overall_status = "ready"
        status_note = f"{len(ready_preds)}/4 zona memprediksi penurunan alami {horizon_min} mnt (tanpa penyiraman)."
    elif all_sensor_err:
        overall_status = "sensor_err"
        status_note = "Seluruh sensor kelembapan tanah M1–M4 sedang gagal terbaca."
    else:
        overall_status = "insufficient_data"
        max_ready = max((z["progress"].get("ready_windows", 0) for z in zone_results), default=0)
        status_note = f"Mengumpulkan data latih ({max_ready}/{min_required} jendela 5-mnt pada zona terbaik)."

    now_str = fmt_dt(now_dt)
    target_str = fmt_dt(now_dt + timedelta(minutes=horizon_min))
    summary_metrics = meta.get("summary_metrics") if isinstance(meta.get("summary_metrics"), dict) else {
        "model_version": version,
        "target_mode": "residual_natural_drying",
        "zones_trained": sum(1 for z in zone_results if z["progress"].get("model_ready")),
        "avg_mae": None,
        "avg_baseline_zero_mae": None,
        "avg_r2": None,
    }

    row = {
        "device_id": DEVICE_ID,
        "predicted_at": now_str,
        "target_time": target_str,
        "soil_moisture": soil_moisture,
        "light_intensity": light_intensity,
        "soil_ph": soil_ph,
        "flow_rate_lpm": flow_rate_lpm,
        # Model kebutuhan air (liter) dinonaktifkan sesuai Revisi 5
        "predicted_water_liters": None,
        "predicted_duration_sec": None,
        "fuzzy_duration_sec": None,
        "fuzzy_output": fuzzy_output,
        "predicted_soil_moisture": round(sum(ready_preds) / len(ready_preds), 2) if ready_preds else None,
        "moisture_drop_pct": round(sum(ready_drops) / len(ready_drops), 2) if ready_drops else None,
        "horizon_minutes": horizon_min,
        "dry_threshold_pct": dry_threshold,
        "zones_prediction_json": json.dumps(zone_results),
        "training_progress_json": json.dumps(progress),
        "metrics_json": json.dumps(summary_metrics),
        "model_version": version,
        "status": overall_status,
        "status_note": status_note[:255],
        "created_at": now_str,
        "updated_at": now_str,
    }
    insert_prediction(row)
    print(f"[{overall_status.upper()}] {status_note}")


if __name__ == "__main__":
    main()
