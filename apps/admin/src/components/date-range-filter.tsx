"use client";
import { Stack } from "@mui/material";
import { DatePicker } from "@mui/x-date-pickers";
import type { Dayjs } from "dayjs";
export interface DateRange {
  start: Dayjs | null;
  end: Dayjs | null;
}
export function DateRangeFilter({
  value,
  onChange,
}: {
  value: DateRange;
  onChange: (value: DateRange) => void;
}) {
  return (
    <Stack direction={{ xs: "column", sm: "row" }} spacing={2}>
      <DatePicker
        label="Start date"
        value={value.start}
        maxDate={value.end ?? undefined}
        onChange={(start) => onChange({ ...value, start })}
        slotProps={{ textField: { size: "small" } }}
      />
      <DatePicker
        label="End date"
        value={value.end}
        minDate={value.start ?? undefined}
        onChange={(end) => onChange({ ...value, end })}
        slotProps={{ textField: { size: "small" } }}
      />
    </Stack>
  );
}
