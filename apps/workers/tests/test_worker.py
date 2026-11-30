"""Unit tests use isolated mocks, never property records."""

import base64
import json
import threading
import time
from unittest.mock import Mock

from redis.exceptions import ConnectionError

from propertyradar_workers.__main__ import (
    EXTRACTION_RESULTS,
    HEARTBEAT_TTL,
    healthy,
    process_task,
    run,
)
from propertyradar_workers.adapters import (
    AdapterError,
    AdapterRegistry,
    CsvAdapter,
    HtmlAdapter,
    RestAdapter,
    RssAdapter,
)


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


def test_structured_adapters_bound_and_parse_fixture_content():
    assert RestAdapter().extract(b'{"data":[{"id":"fixture-1"}]}', {}) == [{"id": "fixture-1"}]
    assert CsvAdapter().extract(b"id,label\nfixture-1,Sample fixture record\n", {}) == [
        {"id": "fixture-1", "label": "Sample fixture record"}
    ]
    assert RssAdapter().extract(
        b"<rss><channel><item><title>fixture</title></item></channel></rss>", {}
    ) == [{"title": "fixture"}]
    assert HtmlAdapter().extract(
        b"<title>Fixture</title><meta name='description' content='Isolated test'>", {}
    ) == [{"title": "Fixture", "metadata": {"description": "Isolated test"}}]
    try:
        AdapterRegistry.standard().extract("unknown", b"x", {})
    except AdapterError:
        pass
    else:
        raise AssertionError("Unknown adapter must fail closed")


def test_csv_records_are_bounded_and_xml_entities_are_rejected():
    csv_content = b"id\n" + b"fixture\n" * 600
    assert len(CsvAdapter().extract(csv_content, {})) == 500
    try:
        RssAdapter().extract(b'<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss/>', {})
    except AdapterError:
        pass
    else:
        raise AssertionError("XML entity declarations must fail closed")


def test_worker_extracts_and_reports_bounded_task():
    client = Mock()
    task = {
        "task_id": "fixture-task-1",
        "adapter_type": "rest",
        "content_base64": base64.b64encode(b'{"data":[{"id":"fixture-1"}]}').decode(),
        "config": {},
    }
    process_task(client, json.dumps(task))
    client.lpush.assert_called_once()
    assert client.lpush.call_args.args[0] == EXTRACTION_RESULTS
    assert json.loads(client.lpush.call_args.args[1]) == {
        "task_id": "fixture-task-1",
        "status": "completed",
        "records": [{"id": "fixture-1"}],
    }
