import json
import logging
import os
import signal
import threading
import time
import uuid
from datetime import datetime, timedelta, timezone
from typing import Any, Dict, List, Optional, Tuple

import paho.mqtt.client as mqtt
import requests

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
)

try:
    from zoneinfo import ZoneInfo

    LOCAL_TZ = ZoneInfo("Asia/Jakarta")
except Exception:
    LOCAL_TZ = timezone(timedelta(hours=7))

MQTT_HOST = os.getenv("MQTT_HOST", "broker.hivemq.com")
MQTT_PORT = int(os.getenv("MQTT_PORT", "1883"))
MQTT_TOPIC = os.getenv("MQTT_TOPIC", "smartirrigation/projek01/data")
MQTT_CMD_TOPIC = os.getenv("MQTT_CMD_TOPIC", "smartirrigation/projek01/cmd")
MQTT_USERNAME = os.getenv("MQTT_USERNAME", "")
MQTT_PASSWORD = os.getenv("MQTT_PASSWORD", "")

API_BASE_URL = os.getenv("API_BASE_URL", "[http://127.0.0.1/api/ingest](http://127.0.0.1/api/ingest)")
_API_BASE_CLEAN = API_BASE_URL.rstrip("/")
_DEFAULT_COMMANDS_API = (
    _API_BASE_CLEAN[: -len("/ingest")] + "/commands"
    if _API_BASE_CLEAN.endswith("/ingest")
    else _API_BASE_CLEAN + "/commands"
)
COMMANDS_API_BASE_URL = os.getenv("COMMANDS_API_BASE_URL", _DEFAULT_COMMANDS_API)
BRIDGE_API_TOKEN = os.getenv("BRIDGE_API_TOKEN", "").strip()
CMD_POLL_INTERVAL_SEC = float(os.getenv("CMD_POLL_INTERVAL_SEC", "1.0"))

DEFAULT_DEVICE_ID = os.getenv("DEVICE_ID", "okra-tpst-01")
TELEMETRY_INTERVAL_SEC = float(os.getenv("TELEMETRY_INTERVAL_SEC", "10"))
REQUEST_TIMEOUT = float(os.getenv("REQUEST_TIMEOUT", "10"))

STOP_EVENT = threading.Event()
MQTT_CONNECTED = threading.Event()

# State lokal bridge untuk throttling telemetry & pelacakan sesi irigasi
STATE: Dict[str, Any] = {
    "last_telemetry_ts": 0.0,
    "last_status_log_ts": 0.0,
    "last_cmd_err_log_ts": 0.0,
    "last_signature": None,
    "last_total_liter": None,
    "session_active": False,
    "session_started_at": None,
    "session_mode": "AUTO",
    "session_moisture_start": None,
    "session_light_start": None,
    "session_valve_used": False,
    "session_volume_l": 0.0,
}


def now_local() -> datetime:
    return datetime.now(LOCAL_TZ)


def fmt_dt(dt: datetime) -> str:
    return dt.strftime("%Y-%m-%d %H:%M:%S")


def to_float(val: Any) -> Optional[float]:
    if val is None or val == "":
        return None
    try:
        return float(val)
    except (TypeError, ValueError):
        return None


def to_int(val: Any) -> Optional[int]:
    if val is None or val == "":
        return None
    try:
        return int(float(val))
    except (TypeError, ValueError):
        return None


def to_bool(val: Any) -> bool:
    if isinstance(val, bool):
        return val
    if isinstance(val, (int, float)):
        return bool(int(val))
    if isinstance(val, str):
        return val.strip().lower() in {"1", "true", "on", "open", "menyala", "terbuka", "aktif"}
    return False


# --- Fungsi keanggotaan identik dengan fuzzy.ino milik Septhian ---
def trapmf(x: float, a: float, b: float, c: float, d: float) -> float:
    if x <= a or x >= d:
        return 0.0
    if b <= x <= c:
        return 1.0
    if a < x < b:
        return (x - a) / (b - a)
    return (d - x) / (d - c)


def trimf(x: float, a: float, b: float, c: float) -> float:
    if x <= a or x >= c:
        return 0.0
    if x == b:
        return 1.0
    if a < x < b:
        return (x - a) / (b - a)
    return (c - x) / (c - b)


def classify_light(cahaya_w: Optional[float]) -> Optional[str]:
    if cahaya_w is None:
        return None
    x = max(0.0, min(1000.0, cahaya_w))
    candidates = [
        (trapmf(x, 0, 0, 100, 300), "Mendung"),
        (trimf(x, 200, 450, 700), "Cerah"),
        (trapmf(x, 600, 800, 1000, 1000), "Terik"),
    ]
    return max(candidates, key=lambda item: item[0])[1]


def classify_moisture(moisture: Optional[float]) -> Optional[str]:
    if moisture is None:
        return None
    x = max(0.0, min(100.0, moisture))
    candidates = [
        (trapmf(x, 0, 0, 25, 45), "Kering"),
        (trimf(x, 35, 55, 75), "Lembab"),
        (trapmf(x, 65, 80, 100, 100), "Basah"),
    ]
    return max(candidates, key=lambda item: item[0])[1]


def parse_esp32_payload(raw: Dict[str, Any]) -> Tuple[Dict[str, Any], Dict[str, Any], Dict[str, Any]]:
    ts = now_local()
    device_id = str(raw.get("device_id") or DEFAULT_DEVICE_ID)

    raw_mode = str(raw.get("mode") or "MANUAL").strip().upper()
    is_auto = raw_mode.startswith("AUTO")
    control_mode = "AUTO" if is_auto else "MANUAL"

    # Filter sensor error: ESP32 mengirim -1 jika pH / BH1750 gagal terbaca
    raw_ph = to_float(raw.get("ph"))
    ph_ok = raw_ph is not None and 0.0 <= raw_ph <= 14.0
    soil_ph = round(raw_ph, 2) if ph_ok else None

    raw_cahaya = to_float(raw.get("cahaya_w"))
    bh1750_ok = raw_cahaya is not None and raw_cahaya >= 0.0
    light_intensity = round(raw_cahaya, 2) if bh1750_ok else None

    pump_on = to_bool(raw.get("pompa_on"))
    pump_pwm = max(0, min(255, to_int(raw.get("pompa_pwm")) or 0))
    flow_rate_lpm = max(0.0, round(to_float(raw.get("flow_lpm")) or 0.0, 2))
    total_volume_l = max(0.0, round(to_float(raw.get("total_liter")) or 0.0, 2))

    # Parsing 4 zona (M1..M4, V1..V4, pwmZona, rules[{r, a}])
    moistures: Dict[int, Optional[float]] = {1: None, 2: None, 3: None, 4: None}
    zones: List[Dict[str, Any]] = []
    raw_zones = raw.get("zona") if isinstance(raw.get("zona"), list) else []

    for z in raw_zones:
        if not isinstance(z, dict):
            continue
        zid = to_int(z.get("id"))
        if zid is None or not (1 <= zid <= 4):
            continue

        z_ok = to_bool(z.get("ok"))
        z_lembab_raw = to_float(z.get("lembab"))
        if z_ok and z_lembab_raw is not None and 0.0 <= z_lembab_raw <= 100.0:
            z_lembab = round(z_lembab_raw, 1)
        else:
            z_ok = False
            z_lembab = None

        moistures[zid] = z_lembab
        z_pwm = max(0, min(255, to_int(z.get("pwm")) or 0))
        z_valve = to_bool(z.get("valve"))

        # Redam sisa ruleAktifZona dari ESP32 ketika mode bukan AUTO_FUZZY
        z_rules: List[Dict[str, Any]] = []
        if is_auto and isinstance(z.get("rules"), list):
            for ro in z["rules"]:
                if not isinstance(ro, dict):
                    continue
                r_num = to_int(ro.get("r"))
                alpha = to_float(ro.get("a"))
                if r_num is not None and 1 <= r_num <= 9 and alpha is not None and 0.0 < alpha <= 1.0:
                    z_rules.append({"r": r_num, "a": round(alpha, 2)})
            z_rules.sort(key=lambda item: item["r"])

        zones.append(
            {
                "id": zid,
                "ok": z_ok,
                "lembab": z_lembab,
                "pwm": z_pwm,
                "valve": z_valve,
                "rules": z_rules,
            }
        )

    zones.sort(key=lambda item: item["id"])
    valid_m = [m for m in moistures.values() if m is not None]
    soil_moisture = round(sum(valid_m) / len(valid_m), 2) if valid_m else None

    valve_on = any(z["valve"] for z in zones)
    moisture_label = classify_moisture(soil_moisture)
    light_label = classify_light(light_intensity)

    if is_auto:
        dom_parts = []
        for z in zones:
            if not z["ok"]:
                dom_parts.append(f"Z{z['id']}:ERR")
            elif z["rules"]:
                top = max(z["rules"], key=lambda item: item["a"])
                dom_parts.append(f"Z{z['id']}:R{top['r']}({top['a']:.2f})")
        active_rule = " | ".join(dom_parts) if dom_parts else "Tidak ada rule aktif"
        fuzzy_output: Optional[float] = float(pump_pwm)
    else:
        active_rule = None
        fuzzy_output = None

    any_soil_err = any(not z["ok"] for z in zones)
    if (not bh1750_ok) or (not ph_ok) or any_soil_err:
        failsafe_state = "SENSOR ERR"
    else:
        failsafe_state = "OK"

    telemetry_payload = {
        "device_id": device_id,
        "control_mode": control_mode,
        "recorded_at": fmt_dt(ts),
        "moisture_1": moistures[1],
        "moisture_2": moistures[2],
        "moisture_3": moistures[3],
        "moisture_4": moistures[4],
        "soil_moisture": soil_moisture,
        "light_intensity": light_intensity,
        "bh1750_ok": bh1750_ok,
        "soil_ph": soil_ph,
        "ph_ok": ph_ok,
        "flow_rate_lpm": flow_rate_lpm,
        "total_volume_l": total_volume_l,
        "pump_on": pump_on,
        "pump_pwm": pump_pwm,
        "moisture_label": moisture_label,
        "light_label": light_label,
        "active_rule": active_rule,
        "fuzzy_duration_sec": 0,
        "fuzzy_output": fuzzy_output,
        "zones": zones,
    }

    status_payload = {
        "device_id": device_id,
        "lora_online": True,
        "mqtt_connected": True,
        "rssi": to_int(raw.get("rssi")),
        "bh1750_ok": bh1750_ok,
        "ph_ok": ph_ok,
        "control_mode": control_mode,
        "raw_mode": raw_mode,
        "pump_on": pump_on,
        "pump_pwm": pump_pwm,
        "valve_on": valve_on,
        "remaining_sec": 0,
        "total_volume_l": total_volume_l,
        "failsafe_state": failsafe_state,
        "last_seen_at": fmt_dt(ts),
        "zones": zones,
    }

    meta = {
        "ts": ts,
        "device_id": device_id,
        "control_mode": control_mode,
        "pump_on": pump_on,
        "valve_on": valve_on,
        "valve_sig": tuple((z["id"], z["valve"]) for z in zones),
        "soil_moisture": soil_moisture,
        "light_intensity": light_intensity,
        "total_volume_l": total_volume_l,
        "failsafe_state": failsafe_state,
    }

    return telemetry_payload, status_payload, meta


def forward_payload(endpoint_suffix: str, payload: Dict[str, Any], log_info: bool = True) -> None:
    url = f"{API_BASE_URL.rstrip('/')}/{endpoint_suffix.lstrip('/')}"
    resp = requests.post(url, json=payload, timeout=REQUEST_TIMEOUT)
    resp.raise_for_status()
    if log_info:
        logging.info("POST %s -> HTTP %s", url, resp.status_code)


def track_irrigation_session(meta: Dict[str, Any]) -> None:
    total = meta["total_volume_l"]
    prev = STATE["last_total_liter"]
    if prev is None:
        delta = 0.0
    elif total >= prev:
        delta = total - prev
    else:
        # ESP32 restart atau RESET_FLOW -> counter total_liter reset
        delta = total
        logging.info(
            "Counter total_liter reset terdeteksi (%.2f -> %.2f L), delta=%.2f L",
            prev,
            total,
            delta,
        )
    STATE["last_total_liter"] = total

    ts: datetime = meta["ts"]
    pump_on: bool = meta["pump_on"]

    if pump_on and not STATE["session_active"]:
        STATE["session_active"] = True
        STATE["session_started_at"] = ts
        STATE["session_mode"] = meta["control_mode"]
        STATE["session_moisture_start"] = meta["soil_moisture"]
        STATE["session_light_start"] = meta["light_intensity"]
        STATE["session_valve_used"] = meta["valve_on"]
        STATE["session_volume_l"] = max(0.0, delta)
        logging.info("Sesi irigasi dimulai (%s)", meta["control_mode"])
    elif pump_on and STATE["session_active"]:
        STATE["session_volume_l"] += max(0.0, delta)
        if meta["valve_on"]:
            STATE["session_valve_used"] = True
    elif (not pump_on) and STATE["session_active"]:
        STATE["session_volume_l"] += max(0.0, delta)
        started: datetime = STATE["session_started_at"] or ts
        duration_sec = max(1, int((ts - started).total_seconds()))
        irr_payload = {
            "device_id": meta["device_id"],
            "mode": STATE["session_mode"],
            "soil_moisture_start": STATE["session_moisture_start"],
            "light_intensity_start": STATE["session_light_start"],
            "duration_sec": duration_sec,
            "volume_liters": round(STATE["session_volume_l"], 2),
            "pump_used": True,
            "valve_used": STATE["session_valve_used"],
            "failsafe_state": meta["failsafe_state"],
            "status": "Selesai",
            "started_at": fmt_dt(started),
            "ended_at": fmt_dt(ts),
        }
        forward_payload("irrigation", irr_payload, log_info=True)
        STATE["session_active"] = False
        STATE["session_started_at"] = None
        STATE["session_volume_l"] = 0.0


def ack_command(cmd_id: int, status: str, error: Optional[str] = None) -> None:
    url = f"{COMMANDS_API_BASE_URL.rstrip('/')}/{cmd_id}/ack"
    body: Dict[str, Any] = {"status": status}
    if error:
        body["error"] = error[:255]
    try:
        resp = requests.post(
            url,
            json=body,
            headers={"X-Bridge-Token": BRIDGE_API_TOKEN},
            timeout=REQUEST_TIMEOUT,
        )
        resp.raise_for_status()
    except Exception as exc:
        logging.error("Gagal mengirim ACK CMD #%s (%s): %s", cmd_id, status, exc)


def poll_and_dispatch_commands(client: mqtt.Client) -> None:
    if not BRIDGE_API_TOKEN or not MQTT_CONNECTED.is_set():
        return

    url = f"{COMMANDS_API_BASE_URL.rstrip('/')}/pending"
    try:
        resp = requests.get(
            url,
            params={"device_id": DEFAULT_DEVICE_ID, "limit": 10},
            headers={"X-Bridge-Token": BRIDGE_API_TOKEN},
            timeout=REQUEST_TIMEOUT,
        )
        resp.raise_for_status()
        data = resp.json()
    except Exception as exc:
        now_mono = time.monotonic()
        if now_mono - STATE["last_cmd_err_log_ts"] >= 30.0:
            logging.error("Gagal mengambil antrean perintah (%s): %s", url, exc)
            STATE["last_cmd_err_log_ts"] = now_mono
        return

    commands = data.get("commands") if isinstance(data, dict) else None
    if not isinstance(commands, list):
        return

    for item in commands:
        if not isinstance(item, dict):
            continue
        cmd_id = to_int(item.get("id"))
        payload = item.get("payload")
        if cmd_id is None or not isinstance(payload, dict) or not isinstance(payload.get("cmd"), str):
            if cmd_id is not None:
                ack_command(cmd_id, "failed", "Format payload perintah tidak valid")
            continue

        payload_str = json.dumps(payload, separators=(",", ":"))
        try:
            info = client.publish(MQTT_CMD_TOPIC, payload_str, qos=1, retain=False)
            info.wait_for_publish(timeout=5.0)
            if info.rc == mqtt.MQTT_ERR_SUCCESS and info.is_published():
                ack_command(cmd_id, "sent")
                logging.info("CMD #%s terkirim -> %s: %s", cmd_id, MQTT_CMD_TOPIC, payload_str)
            else:
                err = f"Publish MQTT gagal (rc={info.rc}, published={info.is_published()})"
                ack_command(cmd_id, "failed", err)
                logging.error("CMD #%s gagal: %s", cmd_id, err)
        except Exception as exc:
            err = f"Exception publish MQTT: {exc}"
            ack_command(cmd_id, "failed", err)
            logging.error("CMD #%s gagal: %s", cmd_id, err)


def on_connect(client: mqtt.Client, userdata: Any, flags: Any, rc: Any, properties: Any = None) -> None:
    failed = getattr(rc, "is_failure", rc != 0)
    if failed:
        MQTT_CONNECTED.clear()
        logging.error("Gagal konek ke MQTT Broker %s:%s (rc=%s)", MQTT_HOST, MQTT_PORT, rc)
        return
    MQTT_CONNECTED.set()
    logging.info(
        "Terhubung ke MQTT Broker %s:%s, subscribe %s (cmd=%s)",
        MQTT_HOST,
        MQTT_PORT,
        MQTT_TOPIC,
        MQTT_CMD_TOPIC,
    )
    client.subscribe(MQTT_TOPIC)


def on_disconnect(
    client: mqtt.Client,
    userdata: Any,
    disconnect_flags: Any,
    reason_code: Any,
    properties: Any = None,
) -> None:
    MQTT_CONNECTED.clear()
    logging.warning("Terputus dari MQTT Broker %s:%s (rc=%s)", MQTT_HOST, MQTT_PORT, reason_code)


def on_message(client: mqtt.Client, userdata: Any, msg: mqtt.MQTTMessage) -> None:
    try:
        raw = json.loads(msg.payload.decode("utf-8"))
        if not isinstance(raw, dict):
            logging.warning("Payload bukan objek JSON pada topik %s", msg.topic)
            return

        telemetry_payload, status_payload, meta = parse_esp32_payload(raw)
        now_mono = time.monotonic()
        signature = (meta["control_mode"], meta["pump_on"], meta["valve_sig"])
        state_changed = signature != STATE["last_signature"]

        # Selalu perbarui device_statuses agar dashboard tetap real-time
        log_status = state_changed or (now_mono - STATE["last_status_log_ts"] >= 30.0)
        forward_payload("status", status_payload, log_info=log_status)
        if log_status:
            STATE["last_status_log_ts"] = now_mono

        # Simpan ke telemetry_readings tiap interval atau saat mode/pompa/valve berubah
        if state_changed or (now_mono - STATE["last_telemetry_ts"] >= TELEMETRY_INTERVAL_SEC):
            forward_payload("telemetry", telemetry_payload, log_info=True)
            STATE["last_telemetry_ts"] = now_mono

        STATE["last_signature"] = signature
        track_irrigation_session(meta)

    except Exception as exc:
        logging.error("Gagal memproses pesan topik %s: %s", msg.topic, exc)


def _handle_stop(signum: int, frame: Any) -> None:
    STOP_EVENT.set()


def main() -> None:
    signal.signal(signal.SIGTERM, _handle_stop)
    signal.signal(signal.SIGINT, _handle_stop)

    client_id = f"okra-vps-bridge-{uuid.uuid4().hex[:8]}"
    logging.info(
        "Memulai okra-mqtt-bridge (host=%s:%s, sub=%s, pub=%s, api=%s, cmd_api=%s, interval=%.1fs, cmd_poll=%.1fs)",
        MQTT_HOST,
        MQTT_PORT,
        MQTT_TOPIC,
        MQTT_CMD_TOPIC,
        API_BASE_URL,
        COMMANDS_API_BASE_URL,
        TELEMETRY_INTERVAL_SEC,
        CMD_POLL_INTERVAL_SEC,
    )
    if not BRIDGE_API_TOKEN:
        logging.warning("BRIDGE_API_TOKEN kosong — polling perintah kontrol web dinonaktifkan!")

    client = mqtt.Client(client_id=client_id, callback_api_version=mqtt.CallbackAPIVersion.VERSION2)
    if MQTT_USERNAME:
        client.username_pw_set(MQTT_USERNAME, MQTT_PASSWORD)
    client.on_connect = on_connect
    client.on_disconnect = on_disconnect
    client.on_message = on_message
    client.reconnect_delay_set(min_delay=2, max_delay=30)
    client.connect_async(MQTT_HOST, MQTT_PORT, keepalive=60)
    client.loop_start()

    try:
        while not STOP_EVENT.is_set():
            poll_and_dispatch_commands(client)
            STOP_EVENT.wait(CMD_POLL_INTERVAL_SEC)
    finally:
        logging.info("Menghentikan okra-mqtt-bridge...")
        client.loop_stop()
        client.disconnect()


if __name__ == "__main__":
    main()
