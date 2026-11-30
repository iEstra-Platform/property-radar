"""Bounded, signal-aware worker heartbeat; no unapproved scraping or AI calls."""

import argparse
import base64
import binascii
import json
import logging
import os
import signal
import threading
import time

from redis import Redis
from redis.exceptions import RedisError

from propertyradar_workers.adapters import AdapterError, AdapterRegistry

HEARTBEAT_KEY = "propertyradar:workers:heartbeat"
HEARTBEAT_TTL = 90
EXTRACTION_QUEUE = "propertyradar:ingestion:extract"
EXTRACTION_RESULTS = "propertyradar:ingestion:extract:results"
MAX_TASK_BYTES = 3 * 1024 * 1024


def healthy(client: Redis) -> bool:
    try:
        heartbeat = client.get(HEARTBEAT_KEY)
        return heartbeat is not None and 0 <= time.time() - float(heartbeat) < HEARTBEAT_TTL
    except (RedisError, ValueError):
        return False


def run(client: Redis, stop: threading.Event) -> None:
    while not stop.is_set():
        try:
            client.set(HEARTBEAT_KEY, str(time.time()), ex=HEARTBEAT_TTL)
            task = client.brpop(EXTRACTION_QUEUE, timeout=1) if not stop.is_set() else None
            if task is not None:
                process_task(client, task[1])
        except RedisError:
            logging.error("Worker heartbeat unavailable; retrying.")
        stop.wait(19)


def process_task(client: Redis, payload: bytes | str) -> None:
    task_id = "unknown"
    try:
        if len(payload) > MAX_TASK_BYTES:
            raise AdapterError("Extraction task exceeds the configured size limit.")
        task = json.loads(payload)
        task_id = str(task.get("task_id", "unknown"))[:100]
        content = base64.b64decode(task["content_base64"], validate=True)
        records = AdapterRegistry.standard().extract(
            str(task["adapter_type"]), content, task.get("config", {})
        )
        response = {"task_id": task_id, "status": "completed", "records": records}
    except (AdapterError, KeyError, TypeError, ValueError, binascii.Error, json.JSONDecodeError):
        response = {
            "task_id": task_id,
            "status": "failed",
            "error": "Extraction input was invalid or unsupported.",
        }
    client.lpush(EXTRACTION_RESULTS, json.dumps(response, separators=(",", ":")))


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--health", action="store_true")
    args = parser.parse_args()
    client = Redis.from_url(
        os.environ.get("REDIS_URL", "redis://localhost:6379/2"),
        socket_connect_timeout=3,
        socket_timeout=3,
    )
    if args.health:
        return 0 if healthy(client) else 1
    stop = threading.Event()
    signal.signal(signal.SIGTERM, lambda *_: stop.set())
    signal.signal(signal.SIGINT, lambda *_: stop.set())
    run(client, stop)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
