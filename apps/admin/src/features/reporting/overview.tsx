"use client";
import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Alert, Box, Button, Grid, Paper, Stack, TextField, Typography } from "@mui/material";
import { BarChart } from "@mui/x-charts/BarChart";
import { api } from "@propertyradar/api-client";

type Overview = {
  range: { from: string; to: string };
  freshness: string;
  users: { total: number; active_accounts: number; active_in_last_30_days: number; verified: number; new_registrations: number };
  subscriptions: { active: number; trialing: number; cancelled_in_range: number; mrr_minor: number | null; arr_minor: number | null; recurring_commitments: number | null; mrr_definition: string };
  financial: { gross_collections_minor: number; refunds_minor: number; chargebacks_minor: number; gateway_fees_minor: number; net_collections_minor: number; recorded_net_settlements_minor: number; outstanding_invoices_minor: number; failed_payment_attempts: number; confirmed_charges: number; fee_definition: string };
  catalog: { published_listings: number; pending_listing_verifications: number; published_developments: number; unverified_condo_source_claims: number };
  operations: { failed_ingestion_runs: number; ai_requests: number; ai_tokens: number; ai_estimated_cost_minor: number };
  registrations_by_day: { day: string; count: number }[];
};
const pesos = (minor: number) => new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", maximumFractionDigits: 2 }).format(minor / 100);

export function ReportingOverview() {
  const now = new Date();
  const [to, setTo] = useState(now.toISOString().slice(0, 10));
  const [from, setFrom] = useState(new Date(now.getTime() - 29 * 86400000).toISOString().slice(0, 10));
  const query = useQuery({ queryKey: ["reporting-overview", from, to], queryFn: ({ signal }) => api<{ data: Overview }>(`/admin/reports/overview?from=${from}&to=${to}`, { signal }), enabled: Boolean(from && to) });
  const report = query.data?.data;
  const metric = (label: string, value: string | number, detail?: string) => <Paper variant="outlined" sx={{ p: 2, height: "100%" }}><Typography variant="body2" color="text.secondary">{label}</Typography><Typography variant="h5" sx={{ mt: 1, fontVariantNumeric: "tabular-nums" }}>{value}</Typography>{detail && <Typography variant="caption" color="text.secondary">{detail}</Typography>}</Paper>;
  return <Box>
    <Stack direction={{ xs: "column", sm: "row" }} spacing={2} sx={{ mb: 3, justifyContent: "space-between", alignItems: { sm: "center" } }}>
      <Box><Typography component="h1" variant="h1">Financial reports</Typography><Typography color="text.secondary">Platform activity, billing and operations from recorded data.</Typography></Box>
      <Stack direction="row" spacing={1} sx={{ alignItems: "center" }}><TextField type="date" label="From" size="small" value={from} onChange={e => setFrom(e.target.value)} slotProps={{ inputLabel: { shrink: true } }} /><TextField type="date" label="To" size="small" value={to} onChange={e => setTo(e.target.value)} slotProps={{ inputLabel: { shrink: true } }} /><Button onClick={() => void query.refetch()} disabled={query.isFetching}>Refresh</Button></Stack>
    </Stack>
    {query.isError && <Alert severity="error" sx={{ mb: 2 }}>Unable to load report data. Check the selected dates and access permissions.</Alert>}
    {report && <>
      <Typography variant="subtitle1" sx={{ mb: 1 }}>Users and subscriptions</Typography>
      <Grid container spacing={2} sx={{ mb: 3 }}>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Total users", report.users.total, `${report.users.verified.toLocaleString()} verified`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Active in last 30 days", report.users.active_in_last_30_days, "Active accounts with recorded session activity")}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("New registrations", report.users.new_registrations)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Active subscriptions", report.subscriptions.active, `${report.subscriptions.trialing} trials · ${report.subscriptions.cancelled_in_range} cancellations`)}</Grid>
      </Grid>
      <Typography variant="subtitle1" sx={{ mb: 1 }}>Collections</Typography>
      <Grid container spacing={2} sx={{ mb: 3 }}>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Paid MRR", report.subscriptions.mrr_minor == null ? "Unavailable" : pesos(report.subscriptions.mrr_minor), report.subscriptions.recurring_commitments == null ? "Recurring billing is not enabled" : `${report.subscriptions.recurring_commitments} recurring commitments`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Gross collections", pesos(report.financial.gross_collections_minor), `${report.financial.confirmed_charges} confirmed charges`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Refunds and chargebacks", pesos(report.financial.refunds_minor + report.financial.chargebacks_minor))}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Net collections", pesos(report.financial.net_collections_minor), `Fees recorded: ${pesos(report.financial.gateway_fees_minor)}`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Recorded net settlements", pesos(report.financial.recorded_net_settlements_minor))}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Outstanding invoices", pesos(report.financial.outstanding_invoices_minor))}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Failed payment attempts", report.financial.failed_payment_attempts)}</Grid>
      </Grid>
      <Typography variant="subtitle1" sx={{ mb: 1 }}>Catalog and operations</Typography>
      <Grid container spacing={2} sx={{ mb: 3 }}>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Published property listings", report.catalog.published_listings, `${report.catalog.pending_listing_verifications} pending listing verifications`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Condo developments", report.catalog.published_developments, `${report.catalog.unverified_condo_source_claims} unverified source claims`)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("Failed ingestion runs", report.operations.failed_ingestion_runs)}</Grid>
        <Grid size={{ xs: 12, sm: 6, md: 3 }}>{metric("AI usage", `${report.operations.ai_requests.toLocaleString()} requests`, `${report.operations.ai_tokens.toLocaleString()} tokens · estimated ${pesos(report.operations.ai_estimated_cost_minor)}`)}</Grid>
      </Grid>
      <Paper variant="outlined" sx={{ p: 2 }}><Typography variant="subtitle1">New registrations by day</Typography><BarChart height={260} xAxis={[{ scaleType: "band", data: report.registrations_by_day.map(row => row.day) }]} series={[{ data: report.registrations_by_day.map(row => Number(row.count)), label: "Registrations", color: "#338B75" }]} margin={{ left: 48, right: 20, top: 20, bottom: 48 }} /></Paper>
      <Typography variant="caption" color="text.secondary" sx={{ display: "block", mt: 2 }}>Updated {new Date(report.freshness).toLocaleString()}. {report.subscriptions.mrr_definition} {report.financial.fee_definition}</Typography>
    </>}
  </Box>;
}
