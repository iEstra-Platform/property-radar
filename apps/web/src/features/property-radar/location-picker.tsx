"use client";
import { useEffect, useId, useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import type { CatalogOption, CursorPage } from "@propertyradar/shared-types";
import { Button, Input, Select } from "../../components/atoms";
export function LocationPicker({
  value,
  onChange,
  cityOnly = false,
  onQueryChange,
  clearOnQueryChange = true,
}: {
  value: string;
  onChange: (value: string) => void;
  cityOnly?: boolean;
  onQueryChange?: (query: string) => void;
  clearOnQueryChange?: boolean;
}) {
  const [q, setQ] = useState("");
  const inputId = useId();
  const selectId = useId();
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
    `/catalog/lookups/locations?q=${encodeURIComponent(search)}${cityOnly ? "&level=city" : ""}${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`,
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
      <label htmlFor={inputId}>Find a location</label>
      <Input
        id={inputId}
        value={q}
        onChange={(e) => { setQ(e.target.value); if (clearOnQueryChange) onChange(""); onQueryChange?.(e.target.value); }}
        placeholder={cityOnly ? "City or municipality" : "City, municipality or barangay"}
        autoComplete="off"
      />
      <label htmlFor={selectId}>Location</label>
      <Select
        id={selectId}
        value={value}
        onChange={(e) => onChange(e.target.value)}
      >
        <option value="">All locations</option>
        {choices.map((place) => (
          <option key={place.id} value={place.id}>
            {place.name} · {place.level}
            {place.parent_name ? ` · ${place.parent_name}` : ""}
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
