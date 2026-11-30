"use client";

import { useCallback, useEffect, useState } from "react";
import { Alert, Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, Stack, TextField, Typography } from "@mui/material";
import { type GridColDef } from "@mui/x-data-grid";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import type { Dayjs } from "dayjs";
import { ServerGrid, type GridPage, type GridRequest } from "../../components/server-grid";
import { DateRangeFilter } from "../../components/date-range-filter";

type Key = "sources" | "schedules" | "runs" | "failed-jobs" | "raw-records" | "extraction-review" | "duplicates" | "conflicts" | "verification-queue" | "ai-usage" | "ai-budgets" | "source-health";
type Row = { id: string; [key: string]: unknown };
const resources: Record<Key, { title: string; fields: [string, string, number][]; sorts: string[] }> = {
  sources: { title: "Data sources", fields: [["name", "Source", 190], ["category", "Category", 120], ["official_url", "URL", 230], ["adapter_type", "Adapter", 120], ["access_method", "Access", 140], ["reuse_permission_status", "Permission", 130], ["enabled", "Enabled", 90], ["health_status", "Health", 110], ["next_run_at", "Next run", 170]], sorts: ["name", "category", "health_status", "created_at"] },
  schedules: { title: "Collection schedules", fields: [["name", "Source", 200], ["enabled", "Enabled", 90], ["collection_frequency_minutes", "Frequency (min)", 140], ["next_run_at", "Next run", 180], ["health_status", "Health", 120]], sorts: ["name", "next_run_at", "created_at"] },
  runs: { title: "Ingestion runs", fields: [["source", "Source", 180], ["status", "Status", 110], ["trigger_type", "Trigger", 110], ["records_seen", "Seen", 90], ["records_changed", "Changed", 100], ["records_rejected", "Rejected", 100], ["safe_error_message", "Result", 300], ["created_at", "Started", 180]], sorts: ["status", "created_at"] },
  "failed-jobs": { title: "Failed jobs", fields: [["source", "Source", 180], ["status", "Status", 110], ["error_code", "Error code", 140], ["safe_error_message", "Safe error", 320], ["created_at", "Failed", 180]], sorts: ["status", "created_at"] },
  "raw-records": { title: "Raw records", fields: [["source", "Source", 170], ["source_record_id", "Source record", 150], ["source_url", "Source URL", 260], ["content_hash", "Content hash", 250], ["status", "Status", 110], ["created_at", "Captured", 180]], sorts: ["status", "created_at"] },
  "extraction-review": { title: "Extraction review", fields: [["source", "Source", 150], ["domain", "Domain", 100], ["candidate_type", "Type", 130], ["extraction_confidence", "Confidence", 110], ["status", "Status", 120], ["source_url", "Evidence URL", 240], ["created_at", "Captured", 180]], sorts: ["status", "created_at"] },
  duplicates: { title: "Duplicate candidates", fields: [["matching_stage", "Match basis", 140], ["similarity", "Similarity", 100], ["left_candidate", "Candidate A", 250], ["right_candidate", "Candidate B", 250], ["status", "Status", 110], ["created_at", "Detected", 180]], sorts: ["status", "created_at"] },
  conflicts: { title: "Data conflicts", fields: [["candidate_id", "Candidate", 260], ["field_path", "Field", 160], ["current_value", "Observed value", 220], ["proposed_value", "New value", 220], ["status", "Status", 110], ["reason", "Context", 250], ["created_at", "Detected", 180]], sorts: ["status", "created_at"] },
  "verification-queue": { title: "Verification queue", fields: [["source", "Source", 150], ["domain", "Domain", 100], ["candidate_type", "Type", 130], ["extraction_confidence", "Confidence", 110], ["status", "Status", 120], ["review_reason", "Review", 200], ["created_at", "Captured", 180]], sorts: ["status", "created_at"] },
  "ai-usage": { title: "AI usage and cost", fields: [["provider", "Provider", 130], ["model", "Model", 160], ["request_count", "Requests", 100], ["input_tokens", "Input tokens", 120], ["output_tokens", "Output tokens", 120], ["estimated_cost_minor", "Cost (minor units)", 170], ["status", "Status", 110], ["created_at", "Time", 180]], sorts: ["provider", "model", "status", "created_at"] },
  "ai-budgets": { title: "AI budgets", fields: [["period", "Period", 100], ["provider", "Provider", 140], ["model", "Model", 160], ["max_requests", "Max requests", 120], ["max_tokens", "Max tokens", 120], ["max_estimated_cost_minor", "Cost cap (minor)", 160], ["enabled", "Enabled", 100], ["created_at", "Updated", 180]], sorts: ["period", "provider", "created_at"] },
  "source-health": { title: "Source health", fields: [["name", "Source", 200], ["enabled", "Enabled", 90], ["status", "Health", 120], ["consecutive_failures", "Failures", 110], ["last_successful_run_at", "Last success", 180], ["last_failed_run_at", "Last failure", 180], ["last_content_change_at", "Content changed", 180]], sorts: ["status", "created_at"] },
};

export function IngestionResourcePage({ resource }: { resource: string }) {
  const key = resource as Key;
  const settings = resources[key];
  const [search, setSearch] = useState("");
  const [searchInput, setSearchInput] = useState("");
  const [status, setStatus] = useState("");
  const [dates, setDates] = useState<{ start: Dayjs | null; end: Dayjs | null }>({ start: null, end: null });
  const [revision, setRevision] = useState(0);
  const [selected, setSelected] = useState<Row | null>(null);
  useEffect(() => { const timer = setTimeout(() => setSearch(searchInput.trim()), 300); return () => clearTimeout(timer); }, [searchInput]);
  const load = useCallback(async (request: GridRequest, signal: AbortSignal): Promise<GridPage<Row>> => {
    const params = new URLSearchParams({ per_page: String(request.perPage), page: String(request.page) });
    if (search) params.set("q", search);
    if (status) params.set("status", status);
    if (dates.start?.isValid()) params.set("from", dates.start.format("YYYY-MM-DD"));
    if (dates.end?.isValid()) params.set("to", dates.end.format("YYYY-MM-DD"));
    const sort = request.sort[0];
    if (sort?.sort) { params.set("sort", sort.field); params.set("direction", sort.sort); }
    const response = await api<{ data: Row[]; pagination: { has_more?: boolean } }>(`/admin/ingestion/${key}?${params}`, { signal });
    return { rows: response.data, total: -1, hasNextPage: response.pagination.has_more };
  }, [key, search, status, dates]);
  if (!settings) return <Alert severity="error">Unknown ingestion page.</Alert>;
  const columns: GridColDef<Row>[] = settings.fields.map(([field, headerName, width]) => ({ field, headerName, width, sortable: settings.sorts.includes(field), filterable: false, valueFormatter: (value: unknown) => value == null ? "—" : typeof value === "object" ? JSON.stringify(value) : String(value) }));
  const gridScope = `${key}:${revision}:${search}:${status}:${dates.start?.format("YYYY-MM-DD") ?? ""}:${dates.end?.format("YYYY-MM-DD") ?? ""}`;
  if (["sources", "failed-jobs", "extraction-review", "verification-queue", "duplicates", "conflicts", "raw-records"].includes(key)) columns.push({ field: "actions", headerName: "Review", width: 125, sortable: false, filterable: false, renderCell: (params) => <Button onClick={() => setSelected(params.row)}>Open</Button> });
  return <Box>
    <Typography component="h1" variant="h1" gutterBottom>{settings.title}</Typography>
    <Stack direction={{ xs: "column", md: "row" }} spacing={2} sx={{ my: 3 }}>
      <TextField label="Search" size="small" value={searchInput} onChange={(event) => setSearchInput(event.target.value.slice(0, 120))} />
      {!["sources", "schedules", "ai-usage", "ai-budgets"].includes(key) && <TextField label="Status" select size="small" value={status} onChange={(event) => setStatus(event.target.value)} slotProps={{ select: { native: true } }}><option value="">All</option>{(key === "source-health" ? ["healthy", "degraded", "failing", "paused", "disabled"] : key === "duplicates" ? ["open", "same", "different"] : key === "conflicts" ? ["open", "accepted", "rejected"] : ["queued", "running", "completed", "partial", "failed", "pending_review", "approved", "rejected", "captured"]).map((v) => <option key={v} value={v}>{v}</option>)}</TextField>}
      <DateRangeFilter value={dates} onChange={setDates} />
      {key === "sources" && <Button variant="outlined" onClick={() => setSelected({ id: "new-source", action: "create-source" })}>Add source</Button>}
      {key === "ai-budgets" && <Button variant="outlined" onClick={() => setSelected({ id: "new-budget", action: "create-budget" })}>Set budget</Button>}
    </Stack>
    <ServerGrid key={gridScope} resource={`ingestion:${gridScope}`} columns={columns} allowedFields={settings.fields.map(([field]) => field)} load={load} />
    {selected && <ReviewDialog resource={key} row={selected} close={() => setSelected(null)} changed={() => { setSelected(null); setRevision((v) => v + 1); }} />}
  </Box>;
}

function ReviewDialog({ resource, row, close, changed }: { resource: Key; row: Row; close: () => void; changed: () => void }) {
  const [reason, setReason] = useState(""); const [evidence, setEvidence] = useState(""); const [error, setError] = useState(""); const [pending, setPending] = useState(false);
  const [source, setSource] = useState({ name: "", category: "partner", official_url: "", source_owner: "", adapter_type: "rest", access_method: "partner_api", allowed_data_scope: "property listing fields", collection_frequency_minutes: "1440", rate_limit_requests: "1", rate_limit_window_seconds: "60", adapter_config: "{}" });
  const [frequency, setFrequency] = useState(String(row.collection_frequency_minutes ?? 1440));
  const [budget, setBudget] = useState({ period: "day", provider: "", model: "", max_requests: "0", max_tokens: "0", max_estimated_cost_minor: "0", enabled: false });
  const id = String(row.id);
  const rawRecord = useApiData<{ data: { record: Record<string, unknown>; field_provenance: unknown[] } }>(resource === "raw-records" ? `/admin/ingestion/raw-records/${id}` : null);
  const run = async (path: string, body: Record<string, unknown>, method = "POST") => { if (reason.trim().length < 5) { setError("Enter an administrative reason (at least 5 characters)."); return; } setPending(true); setError(""); try { await api(path, { method, body: JSON.stringify({ ...body, reason }) }); changed(); } catch (e) { setError(errorMessage(e)); } finally { setPending(false); } };
  const action = (label: string, path: string, body: Record<string, unknown>) => <Button disabled={pending} onClick={() => void run(path, body)}>{label}</Button>;
  return <Dialog open onClose={close} maxWidth="md" fullWidth><DialogTitle>{row.action === "create-source" ? "Register a source" : row.action === "create-budget" ? "Configure AI budget" : "Review ingestion record"}</DialogTitle><DialogContent dividers><Stack spacing={2}>
    {error && <Alert severity="error">{error}</Alert>}
    {row.action === "create-source" && <>
      <Alert severity="info">New sources start disabled. Permission must be reviewed before unattended collection.</Alert>
      <TextField label="Source name" value={source.name} onChange={(e) => setSource({ ...source, name: e.target.value })} />
      <TextField label="Official HTTPS URL" value={source.official_url} onChange={(e) => setSource({ ...source, official_url: e.target.value })} />
      <TextField label="Source owner" value={source.source_owner} onChange={(e) => setSource({ ...source, source_owner: e.target.value })} />
      <TextField label="Category" select value={source.category} onChange={(e) => setSource({ ...source, category: e.target.value })} slotProps={{ select: { native: true } }}>{["government", "bank", "developer", "broker", "licensed_api", "partner", "other"].map((v) => <option key={v} value={v}>{v}</option>)}</TextField>
      <TextField label="Adapter" select value={source.adapter_type} onChange={(e) => setSource({ ...source, adapter_type: e.target.value })} slotProps={{ select: { native: true } }}>{["rest", "csv", "rss", "html", "pdf", "excel", "partner_webhook"].map((v) => <option key={v} value={v}>{v}</option>)}</TextField>
      <TextField label="Access method" select value={source.access_method} onChange={(e) => setSource({ ...source, access_method: e.target.value })} slotProps={{ select: { native: true } }}>{["public", "partner_api", "partner_feed", "manual_upload"].map((v) => <option key={v} value={v}>{v}</option>)}</TextField>
      <TextField label="Allowed data scope (comma separated)" value={source.allowed_data_scope} onChange={(e) => setSource({ ...source, allowed_data_scope: e.target.value })} />
      <Stack direction={{ xs: "column", sm: "row" }} spacing={2}><TextField label="Frequency (minutes)" type="number" value={source.collection_frequency_minutes} onChange={(e) => setSource({ ...source, collection_frequency_minutes: e.target.value })} /><TextField label="Requests per window" type="number" value={source.rate_limit_requests} onChange={(e) => setSource({ ...source, rate_limit_requests: e.target.value })} /><TextField label="Window (seconds)" type="number" value={source.rate_limit_window_seconds} onChange={(e) => setSource({ ...source, rate_limit_window_seconds: e.target.value })} /></Stack>
      <TextField label="Adapter configuration (JSON)" multiline minRows={3} value={source.adapter_config} onChange={(e) => setSource({ ...source, adapter_config: e.target.value })} />
      <TextField label="Permission evidence URL (optional until review)" value={evidence} onChange={(e) => setEvidence(e.target.value)} />
      <Button disabled={pending} onClick={() => { let config: unknown; try { config = JSON.parse(source.adapter_config); } catch { setError("Adapter configuration must be valid JSON."); return; } void run("/admin/ingestion/sources", { ...source, allowed_data_scope: source.allowed_data_scope.split(",").map((v) => v.trim()).filter(Boolean), collection_frequency_minutes: Number(source.collection_frequency_minutes), rate_limit_requests: Number(source.rate_limit_requests), rate_limit_window_seconds: Number(source.rate_limit_window_seconds), adapter_config: config, permission_evidence_url: evidence || null }); }}>Register disabled source</Button>
    </>}
    {row.action === "create-budget" && <>
      <TextField label="Period" select value={budget.period} onChange={(e) => setBudget({ ...budget, period: e.target.value })} slotProps={{ select: { native: true } }}><option value="day">day</option><option value="month">month</option></TextField>
      <TextField label="Provider key" value={budget.provider} onChange={(e) => setBudget({ ...budget, provider: e.target.value })} />
      <TextField label="Model key" value={budget.model} onChange={(e) => setBudget({ ...budget, model: e.target.value })} />
      <Stack direction={{ xs: "column", sm: "row" }} spacing={2}><TextField label="Max requests" type="number" value={budget.max_requests} onChange={(e) => setBudget({ ...budget, max_requests: e.target.value })} /><TextField label="Max tokens" type="number" value={budget.max_tokens} onChange={(e) => setBudget({ ...budget, max_tokens: e.target.value })} /><TextField label="Max cost (minor units)" type="number" value={budget.max_estimated_cost_minor} onChange={(e) => setBudget({ ...budget, max_estimated_cost_minor: e.target.value })} /></Stack>
      <TextField label="Enabled" select value={String(budget.enabled)} onChange={(e) => setBudget({ ...budget, enabled: e.target.value === "true" })} slotProps={{ select: { native: true } }}><option value="false">Disabled</option><option value="true">Enabled</option></TextField>
      <Button disabled={pending} onClick={() => void run("/admin/ingestion/ai-budgets", { ...budget, max_requests: Number(budget.max_requests), max_tokens: Number(budget.max_tokens), max_estimated_cost_minor: Number(budget.max_estimated_cost_minor) })}>Save budget</Button>
    </>}
    {resource === "raw-records" && rawRecord.data && <Box component="pre" sx={{ whiteSpace: "pre-wrap", overflowWrap: "anywhere", fontSize: 13 }}>{JSON.stringify(rawRecord.data.data, null, 2)}</Box>}
    {!["raw-records"].includes(resource) && row.action !== "create-source" && row.action !== "create-budget" && <Box component="pre" sx={{ whiteSpace: "pre-wrap", overflowWrap: "anywhere", fontSize: 13 }}>{JSON.stringify(row, null, 2)}</Box>}
    {resource === "sources" && row.action !== "create-source" && <>
      <TextField label="Collection frequency (minutes)" type="number" value={frequency} onChange={(e) => setFrequency(e.target.value)} />
      <Button disabled={pending} onClick={() => void run(`/admin/ingestion/sources/${String(row.source_id)}`, { collection_frequency_minutes: Number(frequency) }, "PUT")}>Save schedule</Button>
      <TextField label="Permission evidence URL" value={evidence} onChange={(e) => setEvidence(e.target.value)} />
      {action("Approve permission", `/admin/ingestion/sources/${String(row.source_id)}/permission-review`, { status: "authorized", permission_evidence_url: evidence })}
      {action("Deny permission", `/admin/ingestion/sources/${String(row.source_id)}/permission-review`, { status: "denied", permission_evidence_url: evidence })}
      {action(row.enabled ? "Pause source" : "Enable source", `/admin/ingestion/sources/${String(row.source_id)}/enabled`, { enabled: !row.enabled })}
      {action("Run now", `/admin/ingestion/sources/${String(row.source_id)}/runs`, {})}
    </>}
    {resource === "failed-jobs" && action("Retry run", `/admin/ingestion/runs/${id}/retry`, {})}
    {["extraction-review", "verification-queue"].includes(resource) && <>{action("Approve candidate", `/admin/ingestion/candidates/${String(row.candidate_id)}/review`, { decision: "approved" })}{action("Reject candidate", `/admin/ingestion/candidates/${String(row.candidate_id)}/review`, { decision: "rejected" })}</>}
    {resource === "duplicates" && <>{action("Same property", `/admin/ingestion/duplicates/${String(row.duplicate_id)}/review`, { decision: "same" })}{action("Different properties", `/admin/ingestion/duplicates/${String(row.duplicate_id)}/review`, { decision: "different" })}</>}
    {resource === "conflicts" && <>{action("Accept new value", `/admin/ingestion/conflicts/${String(row.conflict_id)}/review`, { decision: "accepted" })}{action("Keep current value", `/admin/ingestion/conflicts/${String(row.conflict_id)}/review`, { decision: "rejected" })}</>}
    <TextField label="Administrative reason" required multiline minRows={2} value={reason} onChange={(e) => setReason(e.target.value.slice(0, 500))} />
  </Stack></DialogContent><DialogActions><Button onClick={close}>Close</Button></DialogActions></Dialog>;
}
