"""Bounded, deterministic source parsers.

They never fetch, click, authenticate, or execute page code.
"""

from __future__ import annotations

import csv
import io
import itertools
import json
import re
import xml.etree.ElementTree as ET
from dataclasses import dataclass
from html.parser import HTMLParser
from typing import Any, Protocol

MAX_BYTES = 2 * 1024 * 1024
MAX_RECORDS = 500
MAX_PDF_PAGES = 20


class AdapterError(ValueError):
    """Input is invalid, too large, or unsupported by a configured adapter."""


class SourceAdapter(Protocol):
    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]: ...


def _bounded(content: bytes) -> None:
    if not content or len(content) > MAX_BYTES:
        raise AdapterError("Source content is empty or exceeds the 2 MiB limit.")


def _path(value: Any, path: str) -> Any:
    for segment in path.split("."):
        if not isinstance(value, dict):
            return None
        value = value.get(segment)
    return value


class RestAdapter:
    """Parse JSON records from an already-authorized HTTP response."""

    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        try:
            decoded = json.loads(content)
        except (UnicodeDecodeError, json.JSONDecodeError) as exc:
            raise AdapterError("REST response is not valid JSON.") from exc
        records = _path(decoded, str(config.get("records_path", "data")))
        if not isinstance(records, list):
            raise AdapterError("REST response does not match the configured records path.")
        return [row for row in records[:MAX_RECORDS] if isinstance(row, dict)]


class CsvAdapter:
    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        try:
            reader = csv.DictReader(
                io.StringIO(content.decode("utf-8-sig")),
                delimiter=str(config.get("delimiter", ",")),
            )
            if not reader.fieldnames or len(reader.fieldnames) > 100:
                raise AdapterError("CSV requires a bounded header row.")
            return [dict(row) for row in itertools.islice(reader, MAX_RECORDS) if row]
        except (UnicodeDecodeError, csv.Error) as exc:
            raise AdapterError("CSV could not be decoded safely.") from exc


class RssAdapter:
    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        if re.search(rb"<!\s*(DOCTYPE|ENTITY)", content, re.IGNORECASE):
            raise AdapterError("XML DTD and entity declarations are not accepted.")
        try:
            root = ET.fromstring(content)
        except ET.ParseError as exc:
            raise AdapterError("RSS/Atom XML is invalid.") from exc
        records = []
        for item in root.iter():
            if item.tag.rsplit("}", 1)[-1].lower() not in {"item", "entry"}:
                continue
            record = {
                child.tag.rsplit("}", 1)[-1]: "".join(child.itertext()).strip()[:4000]
                for child in item
            }
            for child in item:
                if child.tag.rsplit("}", 1)[-1].lower() == "link" and child.attrib.get("href"):
                    record["link"] = child.attrib["href"][:2000]
            records.append(record)
            if len(records) >= MAX_RECORDS:
                break
        return records


class _MetadataParser(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.title: list[str] = []
        self.metadata: dict[str, str] = {}
        self.in_title = False

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        values = {key.lower(): value for key, value in attrs if value is not None}
        if tag.lower() == "title":
            self.in_title = True
        if tag.lower() == "meta":
            key = values.get("property") or values.get("name")
            if key and values.get("content"):
                self.metadata[key[:120]] = values["content"][:2000]

    def handle_endtag(self, tag: str) -> None:
        if tag.lower() == "title":
            self.in_title = False

    def handle_data(self, data: str) -> None:
        if self.in_title and data.strip():
            self.title.append(data.strip()[:200])


class HtmlAdapter:
    """Read only title/meta tags. It does not execute scripts or infer property facts."""

    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        parser = _MetadataParser()
        try:
            parser.feed(content.decode("utf-8", errors="replace"))
        except Exception as exc:  # HTMLParser is tolerant, but custom parser errors are contained.
            raise AdapterError("HTML metadata could not be parsed.") from exc
        return (
            [{"title": " ".join(parser.title)[:200], "metadata": parser.metadata}]
            if parser.title or parser.metadata
            else []
        )


class PdfAdapter:
    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        try:
            from pypdf import PdfReader

            reader = PdfReader(io.BytesIO(content), strict=True)
        except Exception as exc:
            raise AdapterError("PDF could not be parsed safely.") from exc
        if len(reader.pages) > MAX_PDF_PAGES:
            raise AdapterError("PDF exceeds the 20 page extraction limit.")
        return [
            {"page": i + 1, "text": (page.extract_text() or "")[:12000]}
            for i, page in enumerate(reader.pages)
        ]


class ExcelAdapter:
    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        _bounded(content)
        try:
            from openpyxl import load_workbook

            workbook = load_workbook(io.BytesIO(content), read_only=True, data_only=True)
        except Exception as exc:
            raise AdapterError("Excel workbook could not be parsed safely.") from exc
        sheet_name = str(config.get("sheet", workbook.sheetnames[0]))
        if sheet_name not in workbook.sheetnames:
            raise AdapterError("Configured worksheet does not exist.")
        sheet = workbook[sheet_name]
        rows = sheet.iter_rows(values_only=True)
        headers = next(rows, None)
        if not headers or len(headers) > 100:
            raise AdapterError("Excel worksheet requires a bounded header row.")
        names = [str(value or "").strip()[:120] for value in headers]
        if not all(names):
            raise AdapterError("Excel headers must be non-empty.")
        return [dict(zip(names, row, strict=False)) for row in itertools.islice(rows, MAX_RECORDS)]


class PartnerWebhookAdapter:
    """Normalize a webhook payload only after the caller verifies its signature."""

    def extract(self, content: bytes, config: dict[str, Any]) -> list[dict[str, Any]]:
        return RestAdapter().extract(
            content, {"records_path": str(config.get("records_path", "data"))}
        )


@dataclass(frozen=True)
class AdapterRegistry:
    adapters: dict[str, SourceAdapter]

    @classmethod
    def standard(cls) -> AdapterRegistry:
        return cls(
            {
                "rest": RestAdapter(),
                "rss": RssAdapter(),
                "html": HtmlAdapter(),
                "pdf": PdfAdapter(),
                "excel": ExcelAdapter(),
                "csv": CsvAdapter(),
                "partner_webhook": PartnerWebhookAdapter(),
            }
        )

    def extract(
        self, adapter_type: str, content: bytes, config: dict[str, Any]
    ) -> list[dict[str, Any]]:
        adapter = self.adapters.get(adapter_type)
        if adapter is None:
            raise AdapterError("Browser automation is not available as a general source adapter.")
        return adapter.extract(content, config)
