"use client";
import { useCallback, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Box, Dialog, DialogContent, DialogTitle, Stack, TextField, Typography } from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import { api } from "@propertyradar/api-client";
import { ServerGrid, type GridPage, type GridRequest } from "../../components/server-grid";

type Row = { id: string; reference: string | null; customer: string | null; customer_email: string | null; organization: string | null; invoice_number: string | null; plan: string | null; provider: string; transaction_type: string; gross_minor: number; gateway_fee_minor: number | null; settlement_minor: number | null; currency: string; status: string; paid_at: string | null; created_at: string };
const amount = (value: unknown) => value == null ? "Unknown" : new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(Number(value) / 100);
export function TransactionReport() {
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [provider, setProvider] = useState("");
  const [transactionType, setTransactionType] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [selected, setSelected] = useState<Row | null>(null);
  const detail = useQuery({ queryKey: ["transaction-detail", selected?.id], queryFn: ({ signal }) => api<{ data: { transaction: Record<string, unknown>; attempts: Record<string, unknown>[]; refunds: Record<string, unknown>[]; reconciliation_exceptions: Record<string, unknown>[]; audit: Record<string, unknown>[] } }>(`/admin/reports/transactions/${selected!.id}`, { signal }), enabled: Boolean(selected) });
  const load = useCallback(async (request: GridRequest, signal: AbortSignal): Promise<GridPage<Row>> => {
    const params = new URLSearchParams({ page: String(request.page), per_page: String(request.perPage) });
    if (search.trim()) params.set("q", search.trim().slice(0, 120));
    if (status) params.set("status", status);
    if (provider) params.set("provider", provider);
    if (transactionType) params.set("transaction_type", transactionType);
    if (from) params.set("from", from);
    if (to) params.set("to", to);
    if (request.sort[0]?.sort) { params.set("sort", request.sort[0].field); params.set("direction", request.sort[0].sort); }
    const response = await api<{ data: Row[]; pagination: { total: number | null; has_more: boolean } }>(`/admin/reports/transactions?${params}`, { signal });
    return { rows: response.data, total: response.pagination.total, hasNextPage: response.pagination.has_more };
  }, [from, provider, search, status, to, transactionType]);
  const columns: GridColDef<Row>[] = [
    { field: "reference", headerName: "Transaction reference", width: 220, sortable: false },
    { field: "customer", headerName: "Customer", width: 190, sortable: false, valueGetter: (_, row) => row.customer ? `${row.customer} · ${row.customer_email ?? ""}` : row.organization ? `Legacy organization: ${row.organization}` : "—" },
    { field: "invoice_number", headerName: "Invoice", width: 150, sortable: false }, { field: "plan", headerName: "Plan", width: 150, sortable: false },
    { field: "provider", headerName: "Gateway", width: 120 }, { field: "transaction_type", headerName: "Type", width: 120, sortable: false },
    { field: "payment_method", headerName: "Payment method", width: 170, sortable: false },
    { field: "gross_minor", headerName: "Gross", width: 140, valueFormatter: amount }, { field: "gateway_fee_minor", headerName: "Fee", width: 130, valueFormatter: amount },
    { field: "settlement_minor", headerName: "Net", width: 130, valueFormatter: amount }, { field: "currency", headerName: "Currency", width: 95, sortable: false },
    { field: "status", headerName: "Status", width: 120 }, { field: "paid_at", headerName: "Payment date", width: 190 },
  ];
  return <Box><Typography component="h1" variant="h1" gutterBottom>Payment transactions</Typography><Stack direction={{ xs: "column", md: "row" }} spacing={1} sx={{ mb: 2, flexWrap: "wrap" }}><TextField label="Search customer, legacy organization, invoice or reference" size="small" value={search} onChange={event => setSearch(event.target.value)} sx={{ minWidth: 300 }} /><TextField label="Status" select size="small" value={status} onChange={event => setStatus(event.target.value)} slotProps={{ select: { native: true } }}><option value="">All</option>{["pending", "confirmed", "failed", "reversed"].map(value => <option key={value} value={value}>{value}</option>)}</TextField><TextField label="Gateway" size="small" value={provider} onChange={event => setProvider(event.target.value)} /><TextField label="Transaction type" select size="small" value={transactionType} onChange={event => setTransactionType(event.target.value)} slotProps={{ select: { native: true } }}><option value="">All</option>{["charge", "refund", "chargeback", "adjustment"].map(value => <option key={value} value={value}>{value}</option>)}</TextField><TextField type="date" label="From" size="small" value={from} onChange={event => setFrom(event.target.value)} slotProps={{ inputLabel: { shrink: true } }} /><TextField type="date" label="To" size="small" value={to} onChange={event => setTo(event.target.value)} slotProps={{ inputLabel: { shrink: true } }} /></Stack><ServerGrid resource="financial-transactions" columns={columns} allowedFields={["provider", "gross_minor", "status", "paid_at"]} load={load} onRowClick={row => setSelected(row)} />
    <Dialog open={Boolean(selected)} onClose={() => setSelected(null)} fullWidth maxWidth="md"><DialogTitle>Transaction details</DialogTitle><DialogContent dividers>{detail.isPending ? <Typography>Loading transaction…</Typography> : detail.isError ? <Typography color="error">Unable to load transaction details.</Typography> : detail.data && <Stack spacing={2}><Typography variant="subtitle1">Record</Typography><Box component="pre" sx={{ whiteSpace: "pre-wrap", overflowWrap: "anywhere", fontSize: 13 }}>{JSON.stringify(detail.data.data.transaction, null, 2)}</Box>{(["attempts", "refunds", "reconciliation_exceptions", "audit"] as const).map(section => <Box key={section}><Typography variant="subtitle1">{section.replaceAll("_", " ")}</Typography><Box component="pre" sx={{ whiteSpace: "pre-wrap", overflowWrap: "anywhere", fontSize: 13 }}>{JSON.stringify(detail.data!.data[section], null, 2)}</Box></Box>)}</Stack>}</DialogContent></Dialog>
  </Box>;
}
