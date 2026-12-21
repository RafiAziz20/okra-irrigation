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
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error, r2_score, root_mean_squared_error

BASE_DIR = Path(__file__).resolve().parent
ARTIFACTS_DIR = BASE_DIR / "artifacts"


def load_dotenv_file(env_path: Path) -> None:
    if not env_path.exists():
        return
    for raw_line in env_path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        key = key.strip()
        value = value.strip().strip('"').strip("'")
        if key and key not in os.environ:
            os.environ[key] = value


load_dotenv_file(BASE_DIR / ".env")

try:
    from zoneinfo import ZoneInfo

    LOCAL_TZ = ZoneInfo("Asia/Jakarta")
except Exception:
    LOCAL_TZ = timezone(timedelta(hours=7))

DB_HOST = os.getenv("DB_HOST", "127.0.0.1")
DB_PORT = int(os.getenv("DB_PORT", "3306"))
DB_DATABASE = os.getenv("DB_DATABASE", "okra_irrigation")
DB_USERNAME = os.getenv("DB_USERNAME", "root")
DB_PASSWORD = os.getenv("DB_PASSWORD", "")

DEVICE_ID = os.getenv("DEVICE_ID", "okra-tpst-01")
HORIZON_MINUTES = int(os.getenv("HORIZON_MINUTES", "60"))
GRID_MINUTES = int(os.getenv("GRID_MINUTES", "5"))
DRY_THRESHOLD_PCT = float(os.getenv("DRY_THRESHOLD_PCT", "45.0"))
MIN_ZONE_SAMPLES = int(os.getenv("MIN_SAMPLES_REQUIRED", "36"))
MODEL_VERSION = os.getenv("MODEL_VERSION", "rf_residual_v2_okra")

H_STEPS = max(1, HORIZON_MINUTES // GRID_MINUTES)
LAG_15_STEPS = max(1, 15 // GRID_MINUTES)
LAG_30_STEPS = max(1, 30 // GRID_MINUTES)
PAST_60_STEPS = max(1, 60 // GRID_MINUTES)
MIN_FUTURE_COVERAGE = 0.5  # Minimal 50% bin di [t, t+60m) teramati


def now_local() -> datetime:
    return datetime.now(LOCAL_TZ)


def get_connection():
    return pymysql.connect(
        host=DB_HOST,
        port=DB_PORT,
        user=DB_USERNAME,
        password=DB_PASSWORD,
        database=DB_DATABASE,
        cursorclass=pymysql.cursors.DictCursor,
    )


def get_table_columns(conn, table_name: str) -> Set[str]:
    with conn.cursor() as cur:
        cur.execute(f"SHOW COLUMNS FROM `{table_name}`")
        return {str(row["Field"]) for row in cur.fetchall()}


def load_telemetry(device_id: str) -> pd.DataFrame:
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
            "light_intensity",
            "bh1750_ok",
            "soil_ph",
            "ph_ok",
            "flow_rate_lpm",
            "pump_on",
            "pump_pwm",
            "control_mode",
            "zones_json",
        ]
        selected = [c for c in wanted if c in cols]
        sql = (
            f"SELECT {', '.join(selected)} FROM telemetry_readings "
            "WHERE device_id = %s ORDER BY recorded_at ASC, id ASC"
        )
        with conn.cursor() as cur:
            cur.execute(sql, (device_id,))
            rows = cur.fetchall()
    finally:
        conn.close()

    return pd.DataFrame(rows)


def parse_zone_actuators(row_zones_json: Any, pump_on: float, pump_pwm: float) -> Tuple[Dict[int, float], Dict[int, float], Dict[int, Optional[bool]]]:
    valves: Dict[int, float] = {1: 0.0, 2: 0.0, 3: 0.0, 4: 0.0}
    eff_pwms: Dict[int, float] = {1: 0.0, 2: 0.0, 3: 0.0, 4: 0.0}
    oks: Dict[int, Optional[bool]] = {1: None, 2: None, 3: None, 4: None}

    parsed = row_zones_json
    if isinstance(parsed, (str, bytes)):
        try:
            parsed = json.loads(parsed)
        except Exception:
            parsed = None

    if not isinstance(parsed, list):
        return valves, eff_pwms, oks

    for item in parsed:
        if not isinstance(item, dict):
            continue
        try:
            zid = int(item.get("id", 0))
        except (TypeError, ValueError):
            continue
        if zid not in (1, 2, 3, 4):
            continue

        z_ok = item.get("ok")
        if z_ok is not None:
            oks[zid] = bool(z_ok)

        z_valve = 1.0 if bool(item.get("valve", False)) else 0.0
        try:
            z_pwm = float(item.get("pwm", 0.0) or 0.0)
        except (TypeError, ValueError):
            z_pwm = 0.0
        z_pwm = max(0.0, min(255.0, z_pwm))

        valves[zid] = z_valve
        # Pada mode MANUAL (IRIGASI_ZONA), pwm zona bisa 0 sementara pompa utama 255
        if z_valve > 0.0 and pump_on > 0.0:
            eff_pwms[zid] = z_pwm if z_pwm > 0.0 else max(0.0, min(255.0, pump_pwm))
        else:
            eff_pwms[zid] = 0.0

    return valves, eff_pwms, oks


def prepare_grid(raw_df: pd.DataFrame) -> pd.DataFrame:
    if raw_df.empty:
        return pd.DataFrame()

    df = raw_df.copy()
    df["recorded_at"] = pd.to_datetime(df["recorded_at"], errors="coerce")
    df = df.dropna(subset=["recorded_at"]).sort_values("recorded_at").reset_index(drop=True)
    if df.empty:
        return pd.DataFrame()

    for col in ["moisture_1", "moisture_2", "moisture_3", "moisture_4", "light_intensity", "soil_ph", "flow_rate_lpm", "pump_pwm"]:
        if col not in df.columns:
            df[col] = np.nan
        df[col] = pd.to_numeric(df[col], errors="coerce")

    if "pump_on" not in df.columns:
        df["pump_on"] = 0.0
    df["pump_on"] = df["pump_on"].fillna(0).astype(float).clip(0.0, 1.0)
    df["pump_pwm"] = df["pump_pwm"].fillna(0.0).clip(0.0, 255.0)
    df["flow_rate_lpm"] = df["flow_rate_lpm"].fillna(0.0).clip(lower=0.0)

    # Filter sensor error agar nilai gagal tidak masuk sebagai 0.0 atau 6.5 palsu
    if "bh1750_ok" in df.columns:
        bh_bad = df["bh1750_ok"].isin([0, False])
        df.loc[bh_bad, "light_intensity"] = np.nan
    df.loc[df["light_intensity"] < 0.0, "light_intensity"] = np.nan

    if "ph_ok" in df.columns:
        ph_bad = df["ph_ok"].isin([0, False])
        df.loc[ph_bad, "soil_ph"] = np.nan
    df.loc[(df["soil_ph"] < 0.0) | (df["soil_ph"] > 14.0), "soil_ph"] = np.nan

    z_valves: Dict[int, List[float]] = {1: [], 2: [], 3: [], 4: []}
    z_eff_pwms: Dict[int, List[float]] = {1: [], 2: [], 3: [], 4: []}
    z_ok_bad: Dict[int, List[bool]] = {1: [], 2: [], 3: [], 4: []}

    zones_col = df["zones_json"] if "zones_json" in df.columns else pd.Series([None] * len(df))
    for zj, pon, ppwm in zip(zones_col.tolist(), df["pump_on"].tolist(), df["pump_pwm"].tolist()):
        v_map, e_map, o_map = parse_zone_actuators(zj, pon, ppwm)
        for z in (1, 2, 3, 4):
            z_valves[z].append(v_map[z])
            z_eff_pwms[z].append(e_map[z])
            z_ok_bad[z].append(o_map[z] is False)

    for z in (1, 2, 3, 4):
        m_col = f"moisture_{z}"
        df.loc[pd.Series(z_ok_bad[z], index=df.index), m_col] = np.nan
        df.loc[(df[m_col] < 0.0) | (df[m_col] > 100.0), m_col] = np.nan
        df[f"valve_{z}"] = z_valves[z]
        df[f"eff_pwm_{z}"] = z_eff_pwms[z]

    df["bin_ts"] = df["recorded_at"].dt.floor(f"{GRID_MINUTES}min")

    agg_spec: Dict[str, Any] = {
        "sample_count": ("recorded_at", "count"),
        "light_intensity": ("light_intensity", "mean"),
        "soil_ph": ("soil_ph", "mean"),
        "flow_rate_lpm": ("flow_rate_lpm", "mean"),
        "pump_on": ("pump_on", "mean"),
        "pump_pwm": ("pump_pwm", "mean"),
    }
    for z in (1, 2, 3, 4):
        agg_spec[f"moisture_{z}"] = (f"moisture_{z}", "mean")
        agg_spec[f"valve_{z}"] = (f"valve_{z}", "mean")
        agg_spec[f"eff_pwm_{z}"] = (f"eff_pwm_{z}", "mean")

    grouped = df.groupby("bin_ts").agg(**agg_spec).sort_index()
    if grouped.empty:
        return pd.DataFrame()

    full_idx = pd.date_range(start=grouped.index.min(), end=grouped.index.max(), freq=f"{GRID_MINUTES}min")
    grid = grouped.reindex(full_idx)
    grid.index.name = "bin_ts"
    grid["obs"] = (grid["sample_count"].fillna(0) > 0).astype(float)
    return grid


def zone_feature_columns() -> List[str]:
    return [
        "m_curr",
        "m_lag_15m",
        "m_lag_30m",
        "m_slope_15m",
        "m_slope_30m",
        "light_curr",
        "light_mean_60m_past",
        "light_x_moisture",
        "soil_ph",
        "hour_sin",
        "hour_cos",
        "valve_duty_past_30m",
        "eff_pwm_past_30m",
        "flow_past_30m",
        "valve_duty_future_60m",
        "eff_pwm_future_60m",
    ]


def build_zone_dataset(grid: pd.DataFrame, zone_id: int) -> pd.DataFrame:
    if grid.empty:
        return pd.DataFrame()

    m_col = f"moisture_{zone_id}"
    v_col = f"valve_{zone_id}"
    e_col = f"eff_pwm_{zone_id}"

    out = pd.DataFrame(index=grid.index)
    out["bin_ts"] = grid.index

    # Target murni hasil observasi aktual di t + H (tanpa interpolasi sintetis)
    out["m_curr"] = grid[m_col]
    out["m_future"] = grid[m_col].shift(-H_STEPS)
    out["target_drop"] = out["m_curr"] - out["m_future"]

    # Lag hanya toleransi putus sesaat 1 bin (5 menit)
    m_lag_src = grid[m_col].ffill(limit=1)
    out["m_lag_15m"] = m_lag_src.shift(LAG_15_STEPS)
    out["m_lag_30m"] = m_lag_src.shift(LAG_30_STEPS)
    out["m_slope_15m"] = out["m_curr"] - out["m_lag_15m"]
    out["m_slope_30m"] = out["m_curr"] - out["m_lag_30m"]

    light_src = grid["light_intensity"].ffill(limit=2)
    out["light_curr"] = light_src
    out["light_mean_60m_past"] = light_src.rolling(PAST_60_STEPS, min_periods=1).mean()
    out["light_x_moisture"] = (out["light_curr"] * out["m_curr"]) / 1000.0
    out["soil_ph"] = grid["soil_ph"].ffill(limit=2)

    hour_float = grid.index.hour + (grid.index.minute / 60.0)
    out["hour_sin"] = np.sin(2.0 * math.pi * hour_float / 24.0)
    out["hour_cos"] = np.cos(2.0 * math.pi * hour_float / 24.0)

    out["valve_duty_past_30m"] = grid[v_col].fillna(0.0).rolling(LAG_30_STEPS, min_periods=1).mean()
    out["eff_pwm_past_30m"] = grid[e_col].fillna(0.0).rolling(LAG_30_STEPS, min_periods=1).mean()
    out["flow_past_30m"] = (grid["flow_rate_lpm"].fillna(0.0) * grid[v_col].fillna(0.0)).rolling(LAG_30_STEPS, min_periods=1).mean()

    # Hitung intervensi aktuator pada jendela masa depan [t, t + H) & cakupan observasinya
    obs_sum = pd.Series(0.0, index=grid.index)
    valve_sum = pd.Series(0.0, index=grid.index)
    eff_pwm_sum = pd.Series(0.0, index=grid.index)
    obs_series = grid["obs"]
    valve_series = grid[v_col].fillna(0.0)
    eff_pwm_series = grid[e_col].fillna(0.0)

    for k in range(H_STEPS):
        ok_k = obs_series.shift(-k).fillna(0.0)
        obs_sum += ok_k
        valve_sum += valve_series.shift(-k).fillna(0.0) * ok_k
        eff_pwm_sum += eff_pwm_series.shift(-k).fillna(0.0) * ok_k

    out["future_coverage"] = obs_sum / float(H_STEPS)
    out["valve_duty_future_60m"] = np.where(obs_sum > 0, valve_sum / obs_sum, np.nan)
    out["eff_pwm_future_60m"] = np.where(obs_sum > 0, eff_pwm_sum / obs_sum, np.nan)

    required = [
        "m_curr",
        "m_lag_15m",
        "m_lag_30m",
        "light_curr",
        "light_mean_60m_past",
        "target_drop",
        "valve_duty_future_60m",
        "eff_pwm_future_60m",
    ]
    clean = out[out["future_coverage"] >= MIN_FUTURE_COVERAGE].dropna(subset=required).copy()
    return clean.reset_index(drop=True)


def train_zone_model(ds: pd.DataFrame, features: List[str]) -> Tuple[RandomForestRegressor, Dict[str, Any]]:
    n = len(ds)
    split_idx = max(1, int(n * 0.8))
    cutoff_ts = ds.iloc[split_idx]["bin_ts"]

    # Purged chronological split agar jendela target train (t+60m) tidak bocor ke test
    train_purged = ds[ds["bin_ts"] < (cutoff_ts - pd.Timedelta(minutes=HORIZON_MINUTES))].copy()
    test_df = ds[ds["bin_ts"] >= cutoff_ts].copy()

    if len(train_purged) >= 15 and len(test_df) >= 5:
        train_df = train_purged
        split_method = "purged_chronological"
    else:
        train_df = ds.iloc[:split_idx].copy()
        test_df = ds.iloc[split_idx:].copy()
        split_method = "chronological_no_purge"

    # Median pH dihitung hanya dari train_df untuk mencegah data leakage
    ph_valid = train_df["soil_ph"].dropna()
    ph_median = round(float(ph_valid.median()), 2) if not ph_valid.empty else 6.5

    X_train = train_df[features].copy()
    X_train["soil_ph"] = X_train["soil_ph"].fillna(ph_median)
    y_train = train_df["target_drop"].to_numpy(dtype=float)

    X_test = test_df[features].copy()
    X_test["soil_ph"] = X_test["soil_ph"].fillna(ph_median)
    y_test = test_df["target_drop"].to_numpy(dtype=float)

    model = RandomForestRegressor(
        n_estimators=150,
        max_depth=8,
        min_samples_leaf=3,
        random_state=42,
        n_jobs=-1,
    )
    model.fit(X_train, y_train)

    natural_n = int((ds["valve_duty_future_60m"] <= 0.001).sum())
    irrigated_n = int((ds["valve_duty_future_60m"] > 0.001).sum())

    metrics: Dict[str, Any] = {
        "samples": int(n),
        "train_samples": int(len(train_df)),
        "test_samples": int(len(test_df)),
        "natural_windows": natural_n,
        "irrigated_windows": irrigated_n,
        "split_method": split_method,
        "ph_median": ph_median,
        "mae": None,
        "rmse": None,
        "r2": None,
        "baseline_zero_mae": None,
        "baseline_zero_rmse": None,
        "baseline_mean_mae": None,
        "beats_zero_baseline": None,
        "top_features": [],
    }

    if len(test_df) > 0:
        preds = model.predict(X_test)
        zero_preds = np.zeros_like(y_test)
        mean_preds = np.full_like(y_test, float(np.mean(y_train)))

        mae_val = float(mean_absolute_error(y_test, preds))
        rmse_val = float(root_mean_squared_error(y_test, preds))
        b_zero_mae = float(mean_absolute_error(y_test, zero_preds))
        b_zero_rmse = float(root_mean_squared_error(y_test, zero_preds))
        b_mean_mae = float(mean_absolute_error(y_test, mean_preds))

        metrics["mae"] = round(mae_val, 4)
        metrics["rmse"] = round(rmse_val, 4)
        metrics["baseline_zero_mae"] = round(b_zero_mae, 4)
        metrics["baseline_zero_rmse"] = round(b_zero_rmse, 4)
        metrics["baseline_mean_mae"] = round(b_mean_mae, 4)
        metrics["beats_zero_baseline"] = bool(mae_val < b_zero_mae)

        if len(test_df) >= 2 and float(np.var(y_test)) > 1e-9:
            metrics["r2"] = round(float(r2_score(y_test, preds)), 4)

    importances = sorted(
        zip(features, model.feature_importances_),
        key=lambda item: item[1],
        reverse=True,
    )
    metrics["top_features"] = [
        {"feature": name, "importance": round(float(score), 4)}
        for name, score in importances[:5]
    ]

    return model, metrics


def main() -> None:
    ARTIFACTS_DIR.mkdir(parents=True, exist_ok=True)
    raw_df = load_telemetry(DEVICE_ID)
    grid = prepare_grid(raw_df)
    features = zone_feature_columns()

    trained_at = now_local().strftime("%Y-%m-%d %H:%M:%S")
    meta_zones: Dict[str, Any] = {}
    progress_zones: Dict[str, Any] = {}
    zones_trained = 0
    mae_list: List[float] = []
    b_zero_list: List[float] = []
    r2_list: List[float] = []

    for z in (1, 2, 3, 4):
        ds = build_zone_dataset(grid, z)
        ready_windows = int(len(ds))
        natural_n = int((ds["valve_duty_future_60m"] <= 0.001).sum()) if not ds.empty else 0
        irrigated_n = int((ds["valve_duty_future_60m"] > 0.001).sum()) if not ds.empty else 0
        pct = min(100, int(round((ready_windows / max(1, MIN_ZONE_SAMPLES)) * 100)))
        artifact_file = ARTIFACTS_DIR / f"zone_{z}_model.joblib"

        if ready_windows >= MIN_ZONE_SAMPLES:
            model, metrics = train_zone_model(ds, features)
            joblib.dump(model, artifact_file)
            zones_trained += 1

            if metrics["mae"] is not None:
                mae_list.append(metrics["mae"])
            if metrics["baseline_zero_mae"] is not None:
                b_zero_list.append(metrics["baseline_zero_mae"])
            if metrics["r2"] is not None:
                r2_list.append(metrics["r2"])

            meta_zones[str(z)] = {
                "model_file": artifact_file.name,
                "model_ready": True,
                "features": features,
                "metrics": metrics,
            }
            print(
                f"[OK] Zona M{z}: samples={metrics['samples']} "
                f"(natural={natural_n}, irigasi={irrigated_n}), "
                f"MAE={metrics['mae']} vs baseline_zero={metrics['baseline_zero_mae']}, "
                f"R2={metrics['r2']}"
            )
            model_ready = True
        else:
            if artifact_file.exists():
                artifact_file.unlink()
            meta_zones[str(z)] = {
                "model_file": None,
                "model_ready": False,
                "features": features,
                "metrics": {
                    "samples": ready_windows,
                    "natural_windows": natural_n,
                    "irrigated_windows": irrigated_n,
                },
            }
            print(
                f"[INFO] Zona M{z}: data belum cukup "
                f"({ready_windows}/{MIN_ZONE_SAMPLES} jendela; natural={natural_n}, irigasi={irrigated_n})"
            )
            model_ready = False

        progress_zones[str(z)] = {
            "ready_windows": ready_windows,
            "natural_windows": natural_n,
            "irrigated_windows": irrigated_n,
            "min_required": MIN_ZONE_SAMPLES,
            "pct": pct,
            "model_ready": model_ready,
        }

    # Pastikan artefak lama kebutuhan air tidak tersisa di folder aktif
    for legacy_name in ("water_model.joblib", "moisture_model.joblib"):
        legacy_path = ARTIFACTS_DIR / legacy_name
        if legacy_path.exists():
            legacy_path.unlink()

    first_ts = str(grid.index.min()) if not grid.empty else None
    last_ts = str(grid.index.max()) if not grid.empty else None

    metadata = {
        "model_version": MODEL_VERSION,
        "target_mode": "residual_natural_drying",
        "device_id": DEVICE_ID,
        "grid_minutes": GRID_MINUTES,
        "horizon_minutes": HORIZON_MINUTES,
        "dry_threshold_pct": DRY_THRESHOLD_PCT,
        "min_zone_samples": MIN_ZONE_SAMPLES,
        "last_trained_at": trained_at,
        "summary_metrics": {
            "model_version": MODEL_VERSION,
            "target_mode": "residual_natural_drying",
            "zones_trained": zones_trained,
            "avg_mae": round(sum(mae_list) / len(mae_list), 4) if mae_list else None,
            "avg_baseline_zero_mae": round(sum(b_zero_list) / len(b_zero_list), 4) if b_zero_list else None,
            "avg_r2": round(sum(r2_list) / len(r2_list), 4) if r2_list else None,
        },
        "training_progress": {
            "grid_minutes": GRID_MINUTES,
            "horizon_minutes": HORIZON_MINUTES,
            "dry_threshold_pct": DRY_THRESHOLD_PCT,
            "min_zone_samples": MIN_ZONE_SAMPLES,
            "total_telemetry_rows": int(len(raw_df)),
            "total_grid_bins": int(len(grid)),
            "first_recorded_at": first_ts,
            "last_recorded_at": last_ts,
            "last_trained_at": trained_at,
            "zones": progress_zones,
        },
        "zones": meta_zones,
    }

    (ARTIFACTS_DIR / "metadata.json").write_text(json.dumps(metadata, indent=2), encoding="utf-8")
    print(f"[DONE] metadata.json diperbarui ({zones_trained}/4 zona terlatih).")


if __name__ == "__main__":
    main()
