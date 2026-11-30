"""Unit tests use isolated mocks, never property records."""
import threading
import time
from unittest.mock import Mock

from redis.exceptions import ConnectionError

from propertyradar_workers.__main__ import HEARTBEAT_TTL, healthy, run


def test_health_requires_fresh_heartbeat():
    client = Mock()
    client.get.return_value = str(time.time()).encode()
    assert healthy(client)
    client.get.return_value = b"0"
    assert not healthy(client)
    client.get.return_value = None
    assert not healthy(client)
    client.get.return_value = str(time.time() + 100).encode()
    assert not healthy(client)


def test_health_fails_on_connection_error():
    client = Mock()
    client.get.side_effect = ConnectionError()
    assert not healthy(client)


def test_worker_refreshes_expiring_heartbeat_and_stops():
    client = Mock()
    stop = threading.Event()
    client.set.side_effect = lambda *_args, **_kwargs: stop.set()
    run(client, stop)
    assert client.set.call_args.kwargs["ex"] == HEARTBEAT_TTL
