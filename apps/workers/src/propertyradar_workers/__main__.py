"""Bounded, signal-aware worker heartbeat; no unapproved scraping or AI calls."""
import argparse
import logging
import os
import signal
import threading
import time

from redis import Redis
from redis.exceptions import RedisError

HEARTBEAT_KEY = "propertyradar:workers:heartbeat"
HEARTBEAT_TTL = 90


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
        except RedisError:
            logging.error("Worker heartbeat unavailable; retrying.")
        stop.wait(20)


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
