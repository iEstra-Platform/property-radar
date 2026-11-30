"use client";
import { useState } from "react";
import { Alert, Button, Dialog, DialogActions, DialogContent, DialogTitle, MenuItem, TextField } from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import { api, errorMessage } from "@propertyradar/api-client";
import { ServerGrid, type GridPage, type GridRequest } from "../../components/server-grid";
type Profile = { id: string; display_name: string; slug: string; status: string; organization: string; type: string; verification_status: string; updated_at: string };
type Page = { data: Profile[]; pagination: { total: number; current_page: number; per_page: number } };
const columns: GridColDef<Profile>[] = [
  { field: "display_name", headerName: "Public name", flex: 1, minWidth: 180 }, { field: "organization", headerName: "Organization", flex: 1, minWidth: 180 },
  { field: "type", headerName: "Type", width: 150 }, { field: "verification_status", headerName: "Organization verification", width: 190 },
  { field: "status", headerName: "Profile status", width: 150 }, { field: "updated_at", headerName: "Updated", width: 180 },
];
export function BusinessProfiles() {
  const [row, setRow] = useState<Profile | null>(null); const [status, setStatus] = useState("published"); const [reason, setReason] = useState(""); const [error, setError] = useState(""); const [busy, setBusy] = useState(false); const [notice, setNotice] = useState("");
  async function load(request: GridRequest, signal: AbortSignal): Promise<GridPage<Profile>> {
    const params = new URLSearchParams({ page: String(request.page), per_page: String(request.perPage) });
    if (request.sort[0]) { params.set("sort", request.sort[0].field); params.set("direction", request.sort[0].sort ?? "asc"); }
    for (const filter of request.filter.items) if (filter.value) { if (filter.field === "display_name" || filter.field === "organization") params.set("q", String(filter.value)); if (filter.field === "status") params.set("status", String(filter.value)); }
    const result = await api<Page>(`/admin/marketplace/business-profiles?${params}`, { signal });
    return { rows: result.data, total: result.pagination.total };
  }
  async function review() {
    if (!row) return; setBusy(true); setError(""); setNotice("");
    try { await api(`/admin/marketplace/business-profiles/${row.id}/review`, { method: "PATCH", body: JSON.stringify({ status, reason }) }); setNotice(`Profile ${status}.`); setRow(null); setReason(""); }
    catch (cause) { setError(errorMessage(cause)); } finally { setBusy(false); }
  }
  return <><h1>Business profile verification</h1><p>Only approved profiles for verified organizations appear in the public service directory.</p>{notice && <Alert severity="success">{notice}</Alert>}{error && <Alert severity="error">{error}</Alert>}<ServerGrid resource="marketplace-business-profiles" columns={columns} allowedFields={["display_name","organization","type","verification_status","status","updated_at"]} load={load} onRowClick={(selected) => { setRow(selected); setStatus("published"); }} /><Dialog open={!!row} onClose={() => setRow(null)} fullWidth maxWidth="sm"><DialogTitle>Review business profile</DialogTitle><DialogContent><p>{row?.display_name} · {row?.organization} · {row?.verification_status}</p><TextField select fullWidth label="Decision" value={status} onChange={(event) => setStatus(event.target.value)} sx={{ mt: 1 }}><MenuItem value="published">Approve for publication</MenuItem><MenuItem value="rejected">Reject</MenuItem></TextField><TextField fullWidth multiline minRows={3} label="Review reason" value={reason} onChange={(event) => setReason(event.target.value)} sx={{ mt: 2 }} /></DialogContent><DialogActions><Button onClick={() => setRow(null)}>Cancel</Button><Button disabled={busy || reason.trim().length < 5} onClick={() => void review()}>Record review</Button></DialogActions></Dialog></>;
}
