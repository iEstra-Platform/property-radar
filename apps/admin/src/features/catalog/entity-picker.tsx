"use client";
import { useEffect, useState } from "react";
import { Autocomplete, TextField } from "@mui/material";
import { useApiData } from "@propertyradar/api-client/react";
import type { CatalogOption, CursorPage } from "@propertyradar/shared-types";
export function EntityPicker({
  resource,
  label,
  value,
  onChange,
  required = false,
  disabled = false,
}: {
  resource: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  required?: boolean;
  disabled?: boolean;
}) {
  const [input, setInput] = useState("");
  const [q, setQ] = useState("");
  useEffect(() => {
    const timer = setTimeout(() => setQ(input), 350);
    return () => clearTimeout(timer);
  }, [input]);
  const options = useApiData<CursorPage<CatalogOption>>(
    `/admin/catalog/lookups/${resource}?q=${encodeURIComponent(q)}`,
  );
  const selected = useApiData<CursorPage<CatalogOption>>(
    value ? `/admin/catalog/lookups/${resource}?id=${value}` : null,
  );
  const rows = [
    ...(selected.data?.data ?? []),
    ...(options.data?.data ?? []),
  ].filter(
    (item, i, all) => all.findIndex((other) => other.id === item.id) === i,
  );
  return (
    <Autocomplete
      options={rows}
      disabled={disabled}
      value={rows.find((row) => row.id === value) ?? null}
      filterOptions={(rows) => rows}
      isOptionEqualToValue={(option, value) => option.id === value.id}
      getOptionLabel={(option) =>
        `${option.name}${option.level ? ` · ${option.level}` : ""}${option.psgc_code ? ` · ${option.psgc_code}` : ""}`
      }
      onInputChange={(_, value, reason) => {
        if (reason === "input") setInput(value);
      }}
      onChange={(_, option) => onChange(option?.id ?? "")}
      loading={!options.ready}
      renderInput={(params) => (
        <TextField
          {...params}
          label={label}
          required={required}
          error={!!options.error}
          helperText={
            options.error ?? "Type to search; results are limited to 25."
          }
        />
      )}
    />
  );
}
export function FeaturePicker({
  value,
  onChange,
  disabled = false,
  initial = [],
}: {
  value: string[];
  onChange: (value: string[]) => void;
  disabled?: boolean;
  initial?: CatalogOption[];
}) {
  const [input, setInput] = useState("");
  const [q, setQ] = useState("");
  const [chosen, setChosen] = useState<CatalogOption[]>(initial);
  useEffect(() => {
    const timer = setTimeout(() => setQ(input), 350);
    return () => clearTimeout(timer);
  }, [input]);
  const options = useApiData<CursorPage<CatalogOption>>(
    `/admin/catalog/lookups/features?q=${encodeURIComponent(q)}`,
  );
  const rows = [...chosen, ...(options.data?.data ?? [])].filter(
    (row, i, all) => all.findIndex((other) => other.id === row.id) === i,
  );
  return (
    <Autocomplete
      multiple
      disabled={disabled}
      options={rows}
      value={rows.filter((row) => value.includes(row.id))}
      filterOptions={(rows) => rows}
      getOptionLabel={(row) => row.name}
      isOptionEqualToValue={(a, b) => a.id === b.id}
      onInputChange={(_, value, reason) => {
        if (reason === "input") setInput(value);
      }}
      onChange={(_, values) => {
        setChosen(values);
        onChange(values.map((row) => row.id));
      }}
      renderInput={(params) => (
        <TextField
          {...params}
          label="Property features"
          helperText="Search to add up to 50 configured features."
        />
      )}
    />
  );
}
