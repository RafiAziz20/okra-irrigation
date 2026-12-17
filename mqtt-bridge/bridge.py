import json
import logging
import os
from datetime import datetime, timezone
from typing import Any, Dict, Optional

import paho.mqtt.client as mqtt
import requests

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
)

MQTT_HOST = os.getenv("MQTT_HOST", "127.0.0.1")
MQTT_PORT = int(os.getenv("MQTT_PORT", "1883"))
MQTT_TOPIC_PREFIX = os.getenv("MQTT_TOPIC_PREFIX", "okra/tpst-01")

API_BASE_URL = os.getenv("API_BASE_URL", "http://127.0.0.1:8000/api/ingest")
DEFAULT_DEVICE_ID = os.getenv("DEVICE_ID", "okra-tpst-01")
REQUEST_TIMEOUT = float(os.getenv("REQUEST_TIMEOUT", "10"))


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


def to_bool(val: Any) -> Optional[bool]:
    if val is None:
        return None
    if isinstance(val, bool):
        return val
    if isinstance(val, (int, float)):
        return bool(int(val))
    if isinstance(val, str):
        s = val.strip().lower()
        if s in {"1", "true", "on", "open", "menyala", "terbuka", "aktif"}:
            return True
        if s in {"0", "false", "off", "close", "closed", "mati", "tertutup", "nonaktif"}:
            return False
    return None


def normalize_telemetry(raw: Dict[str, Any]) -> Dict[str, Any]:
    m1 = to_float(raw.get("moisture_1"))
    m2 = to_float(raw.get("moisture_2"))
    m3 = to_float(raw.get("moisture_3"))
    m4 = to_float(raw.get("moisture_4"))

    valid_moistures = [m for m in (m1, m2, m3, m4) if m is not None]
    soil_moisture = to_float(raw.get("soil_moisture"))
    if soil_moisture is None and valid_moistures:
        soil_moisture = round(sum(valid_moistures) / len(valid_moistures), 2)

    # Pisahkan output fuzzy (0-255) dari durasi penyiraman (detik)
    fuzzy_output = to_float(
        raw.get("fuzzy_output") if raw.get("fuzzy_output") is not None else raw.get("output1")
    )
    fuzzy_duration_sec = to_int(
        raw.get("irrigation_duration")
        if raw.get("irrigation_duration") is not None
        else raw.get("fuzzy_duration_sec")
    )

    pump_state = to_bool(
        raw.get("pump_status") if raw.get("pump_status") is not None else raw.get("pump_on")
    )
    valve_state = to_bool(
        raw.get("valve_status") if raw.get("valve_status") is not None else raw.get("valve_on")
    )

    recorded_at = raw.get("recorded_at") or datetime.now(timezone.utc).astimezone().strftime("%Y-%m-%d %H:%M:%S")

    return {
        "device_id": str(raw.get("device_id") or DEFAULT_DEVICE_ID),
        "recorded_at": recorded_at,
        "moisture_1": m1,
        "moisture_2": m2,
        "moisture_3": m3,
        "moisture_4": m4,
        "soil_moisture": soil_moisture,
        "light_intensity": to_float(
            raw.get("light") if raw.get("light") is not None else raw.get("light_intensity")
        ),
        "soil_ph": to_float(
            raw.get("ph") if raw.get("ph") is not None else raw.get("soil_ph")
        ),
        "flow_rate_lpm": to_float(
            raw.get("flow_rate") if raw.get("flow_rate") is not None else raw.get("flow_rate_lpm")
        ),
        "total_volume_l": to_float(
            raw.get("water_volume") if raw.get("water_volume") is not None else raw.get("total_volume_l")
        ),
        "pump_on": pump_state,
        "valve_on": valve_state,
        "fuzzy_duration_sec": fuzzy_duration_sec,
        "fuzzy_output": fuzzy_output,
        "moisture_label": raw.get("moisture_label"),
        "light_label": raw.get("light_label"),
        "active_rule": raw.get("active_rule"),
    }


def forward_payload(endpoint_suffix: str, payload: Dict[str, Any]) -> None:
    url = f"{API_BASE_URL.rstrip('/')}/{endpoint_suffix.lstrip('/')}"
    resp = requests.post(url, json=payload, timeout=REQUEST_TIMEOUT)
    resp.raise_for_status()
    logging.info("POST %s -> HTTP %s", url, resp.status_code)


def on_connect(client: mqtt.Client, userdata: Any, flags: Any, rc: Any, properties: Any = None) -> None:
    topic = f"{MQTT_TOPIC_PREFIX}/#"
    logging.info("Terhubung ke MQTT Broker %s:%s (rc=%s), subscribe %s", MQTT_HOST, MQTT_PORT, rc, topic)
    client.subscribe(topic)


def on_message(client: mqtt.Client, userdata: Any, msg: mqtt.MQTTMessage) -> None:
    try:
        raw = json.loads(msg.payload.decode("utf-8"))
        if not isinstance(raw, dict):
            logging.warning("Payload bukan objek JSON pada topik %s", msg.topic)
            return

        if msg.topic.endswith("/telemetry"):
            forward_payload("telemetry", normalize_telemetry(raw))
        elif msg.topic.endswith("/irrigation"):
            normalized_irr = {
                "device_id": str(raw.get("device_id") or DEFAULT_DEVICE_ID),
                "mode": str(raw.get("mode") or "AUTO"),
                "duration_sec": to_int(
                    raw.get("irrigation_duration")
                    if raw.get("irrigation_duration") is not None
                    else raw.get("duration_sec")
                ) or 0,
                "volume_liters": to_float(
                    raw.get("water_volume")
                    if raw.get("water_volume") is not None
                    else raw.get("volume_liters")
                ) or 0.0,
                "soil_moisture_start": to_float(raw.get("soil_moisture_start") or raw.get("moisture_1")),
                "light_intensity_start": to_float(raw.get("light_intensity_start") or raw.get("light")),
                "status": str(raw.get("status") or "Selesai"),
                "started_at": raw.get("started_at"),
                "ended_at": raw.get("ended_at"),
            }
            forward_payload("irrigation", normalized_irr)
        elif msg.topic.endswith("/status"):
            normalized_status = {
                "device_id": str(raw.get("device_id") or DEFAULT_DEVICE_ID),
                "lora_online": to_bool(raw.get("lora_online")) if raw.get("lora_online") is not None else True,
                "mqtt_connected": True,
                "rssi": to_int(raw.get("rssi")) or 0,
                "control_mode": str(raw.get("control_mode") or raw.get("mode") or "AUTO"),
                "pump_on": to_bool(raw.get("pump_status") if raw.get("pump_status") is not None else raw.get("pump_on")) or False,
                "valve_on": to_bool(raw.get("valve_status") if raw.get("valve_status") is not None else raw.get("valve_on")) or False,
                "remaining_sec": to_int(raw.get("remaining_sec")) or 0,
                "failsafe_state": str(raw.get("failsafe_state") or "OK"),
            }
            forward_payload("status", normalized_status)
        else:
            logging.info("Topik tidak dipetakan: %s", msg.topic)
    except Exception as exc:
        logging.error("Gagal memproses pesan topik %s: %s", msg.topic, exc)


def main() -> None:
    client = mqtt.Client(callback_api_version=mqtt.CallbackAPIVersion.VERSION2)
    client.on_connect = on_connect
    client.on_message = on_message
    client.connect(MQTT_HOST, MQTT_PORT, keepalive=60)
    client.loop_forever()


if __name__ == "__main__":
    main()