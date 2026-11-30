"use client";
import { useEffect, useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import type { CatalogOption, CursorPage } from "@propertyradar/shared-types";
import { Button, Input, Select } from "../../components/atoms";
export function LocationPicker({
  value,
  onChange,
}: {
  value: string;
  onChange: (value: string) => void;
}) {
  const [q, setQ] = useState("");
  const [search, setSearch] = useState("");
  const [cursor, setCursor] = useState("");
  useEffect(() => {
    const timer = setTimeout(() => {
      setSearch(q);
      setCursor("");
    }, 350);
    return () => clearTimeout(timer);
  }, [q]);
  const options = useApiData<CursorPage<CatalogOption>>(
    `/catalog/lookups/locations?q=${encodeURIComponent(search)}${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`,
  );
  const selected = useApiData<CursorPage<CatalogOption>>(
    value ? `/catalog/lookups/locations?id=${encodeURIComponent(value)}` : null,
  );
  const choices = [
    ...(selected.data?.data ?? []),
    ...(options.data?.data ?? []),
  ].filter(
    (item, index, all) =>
      all.findIndex((other) => other.id === item.id) === index,
  );
  return (
    <div className="filter-location">
      <label htmlFor="location-search">Find a location</label>
      <Input
        id="location-search"
        value={q}
        onChange={(e) => setQ(e.target.value)}
        placeholder="City, municipality or barangay"
        autoComplete="off"
      />
      <label htmlFor="location-select">Location</label>
      <Select
        id="location-select"
        value={value}
        onChange={(e) => onChange(e.target.value)}
      >
        <option value="">All locations</option>
        {choices.map((place) => (
          <option key={place.id} value={place.id}>
            {place.name} · {place.level}
            {place.psgc_code ? ` · ${place.psgc_code}` : ""}
          </option>
        ))}
      </Select>
      {options.error && <p role="alert">{options.error}</p>}
      {options.data?.pagination.next_cursor && (
        <Button
          type="button"
          onClick={() => setCursor(options.data!.pagination.next_cursor!)}
        >
          More locations
        </Button>
      )}
    </div>
  );
}
