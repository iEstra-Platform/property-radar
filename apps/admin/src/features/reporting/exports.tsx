"use client";
import { useCallback, useState } from "react";
import { Alert, Box, Button, Stack, TextField, Typography } from "@mui/material";
import type { GridColDef, GridRenderCellParams } from "@mui/x-data-grid";
import { api, errorMessage } from "@propertyradar/api-client";
import { ServerGrid, type GridPage, type GridRequest } from "../../components/server-grid";

type ExportRow = { id: string; report_key: string; filters: Record<string, unknown> | string; status: string; failure_code: string | null; completed_at: string | null; expires_at: string | null; created_at: string; requested_by: string; requester_email: string };
export function ReportExports() {
  const [report, setReport] = useState("transactions");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [query, setQuery] = useState("");
  const [reason, setReason] = useState("");
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const [revision, setRevision] = useState(0);
  const load = useCallback(async (request: GridRequest, signal: AbortSignal): Promise<GridPage<ExportRow>> => {
    const response = await api<{ data: ExportRow[]; pagination: { has_more: boolean } }>(`/admin/reports/exports?page=${request.page}&per_page=${request.perPage}`, { signal });
    return { rows: response.data, total: -1, hasNextPage: response.pagination.has_more };
  }, []);
  const columns: GridColDef<ExportRow>[] = [
    { field: "report_key", headerName: "Report", width: 190, sortable: false }, { field: "status", headerName: "Status", width: 130, sortable: false },
    { field: "requested_by", headerName: "Requested by", width: 190, sortable: false, valueGetter: (_, row) => `${row.requested_by} · ${row.requester_email}` },
    { field: "created_at", headerName: "Requested", width: 190, sortable: false }, { field: "completed_at", headerName: "Completed", width: 190, sortable: false }, { field: "expires_at", headerName: "Expires", width: 190, sortable: false },
    { field: "download", headerName: "File", width: 130, sortable: false, filterable: false, renderCell: (params: GridRenderCellParams<ExportRow>) => <Button size="small" disabled={params.row.status !== "completed" || !params.row.expires_at || new Date(params.row.expires_at) <= new Date()} onClick={() => void download(params.row)}>Download CSV</Button> },
  ];
  async function download(row: ExportRow) {
    try {
      const response = await fetch(`/api/v1/admin/reports/exports/${row.id}/download`, { credentials: "include", headers: { Accept: "text/csv" } });
      if (!response.ok) throw new Error("The export is unavailable or has expired.");
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement("a"); link.href = url; link.download = `${row.report_key}-${row.id}.csv`; link.click(); URL.revokeObjectURL(url);
    } catch (cause) { setFeedback(errorMessage(cause)); }
  }
  async function requestExport() {
    setBusy(true); setFeedback("");
    try {
      await api("/admin/reports/exports", { method: "POST", body: JSON.stringify({ report_key: report, from: from || undefined, to: to || undefined, q: query || undefined, reason }) });
      setFeedback("Export queued. Refresh this list to see progress."); setReason(""); setRevision(value => value + 1);
    } catch (cause) { setFeedback(errorMessage(cause)); }
    finally { setBusy(false); }
  }
  return <Box><Typography component="h1" variant="h1" gutterBottom>Report exports</Typography><Typography color="text.secondary" sx={{ mb: 2 }}>Exports run in the background and remain available for 24 hours. Files contain personal and financial information.</Typography>{feedback && <Alert sx={{ mb: 2 }} severity={feedback.startsWith("Export queued") ? "success" : "error"}>{feedback}</Alert>}<Stack direction={{ xs: "column", md: "row" }} spacing={1} sx={{ mb: 3, alignItems: { md: "center" } }}><TextField select label="Report" size="small" value={report} onChange={event => setReport(event.target.value)} slotProps={{ select: { native: true } }}><option value="transactions">Transactions</option><option value="failed-payments">Failed payment attempts</option><option value="outstanding-invoices">Outstanding invoices</option></TextField><TextField type="date" label="From" size="small" value={from} onChange={event => setFrom(event.target.value)} slotProps={{ inputLabel: { shrink: true } }} /><TextField type="date" label="To" size="small" value={to} onChange={event => setTo(event.target.value)} slotProps={{ inputLabel: { shrink: true } }} /><TextField label="Search" size="small" value={query} onChange={event => setQuery(event.target.value)} slotProps={{ htmlInput: { maxLength: 120 } }} /><TextField required label="Reason" size="small" value={reason} onChange={event => setReason(event.target.value)} slotProps={{ htmlInput: { maxLength: 500 } }} /><Button variant="contained" disabled={busy || reason.trim().length < 5} onClick={() => void requestExport()}>Request CSV</Button></Stack><ServerGrid key={`exports-${revision}`} resource={`report-exports-${revision}`} columns={columns} allowedFields={[]} load={load} /></Box>;
}
