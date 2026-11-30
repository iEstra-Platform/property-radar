"use client";
import { useCallback, useState } from "react";
import { Alert, Box, Button, Dialog, DialogActions, DialogContent, DialogTitle, Stack, TextField, Typography } from "@mui/material";
import type { GridColDef, GridRenderCellParams } from "@mui/x-data-grid";
import { api, errorMessage } from "@propertyradar/api-client";
import { ServerGrid, type GridPage, type GridRequest } from "../../components/server-grid";
import { moneyLabel, minorToPeso, pesoToMinor } from "@propertyradar/validation";

type Resource = "plans" | "plan-versions" | "features" | "grants" | "accounts" | "subscriptions" | "invoices" | "payments" | "refunds" | "webhook-events" | "reconciliation-exceptions";
type Row = { id: string; plan_id?: string; interval?: string; amount_minor?: number; features?: Record<string, unknown> | string; [key: string]: unknown };
type PlanVersion = { id: string; plan_name: string; interval: string; amount_minor: number; version: number };
const definitions: Record<Resource, { title: string; fields: [string, string, number][] }> = {
  plans: { title: "Plans", fields: [["name","Plan",180],["code","Code",160],["interval","Billing interval",130],["amount_minor","Price (centavos)",160],["currency","Currency",100],["version","Price version",120],["active_subscriber_count","Active subscribers",140],["confirmed_gross_collections_minor","Confirmed gross (centavos)",220],["status","Status",120]] },
  "plan-versions": { title: "Plan versions", fields: [["plan_name","Plan",180],["version","Version",100],["interval","Interval",120],["amount_minor","Amount (centavos)",160],["trial_days","Trial days",100],["grace_days","Grace days",100],["created_at","Published",190]] },
  features: { title: "Features", fields: [["key","Feature key",240],["type","Type",120],["period","Usage period",120],["description","Description",260]] },
  grants: { title: "Entitlement grants", fields: [["account_id","Billing account",240],["plan_name","Plan",180],["reason","Reason",260],["starts_at","Starts",190],["ends_at","Ends",190],["revoked_at","Revoked",190]] },
  accounts: { title: "Billing accounts", fields: [["kind","Account type",140],["name","Name",200],["currency","Currency",100],["status","Status",120],["created_at","Created",190]] },
  subscriptions: { title: "Subscriptions", fields: [["account_id","Billing account",240],["plan_name","Plan",180],["interval","Interval",100],["amount_minor","Amount (centavos)",170],["status","Status",150],["period_end","Period ends",190],["renewal_at","Renewal date",190]] },
  invoices: { title: "Invoices", fields: [["invoice_number","Invoice",190],["account_id","Billing account",230],["status","Status",120],["currency","Currency",100],["total_minor","Total (centavos)",170],["due_at","Due",180],["paid_at","Paid",180]] },
  payments: { title: "Payments", fields: [["account_id","Billing account",230],["provider","Provider",120],["provider_transaction_ref","Provider reference",220],["transaction_type","Type",120],["currency","Currency",100],["gross_minor","Gross (centavos)",160],["gateway_fee_minor","Confirmed fee",150],["settlement_minor","Settlement",150],["status","Status",120]] },
  refunds: { title: "Refunds", fields: [["transaction_id","Transaction",230],["provider_ref","Provider reference",200],["amount_minor","Amount (centavos)",170],["status","Status",120],["reason","Reason",260],["created_at","Requested",190]] },
  "webhook-events": { title: "Webhook events", fields: [["id","Provider event",240],["environment","Environment",100],["event_type","Event",260],["status","Status",120],["attempts","Attempts",100],["received_at","Received",190],["processed_at","Processed",190],["failure_code","Failure code",180]] },
  "reconciliation-exceptions": { title: "Reconciliation exceptions", fields: [["run_id","Run",110],["transaction_id","Transaction",120],["category","Category",180],["status","Status",120],["reviewed_at","Reviewed",190],["reason","Reason",260],["created_at","Created",190]] },
};
const sortable: Record<Resource, string[]> = { plans:["name","amount_minor","version","status"],"plan-versions":["plan_name","version","amount_minor","created_at"],features:["key","type","period"],grants:["plan_name","starts_at","ends_at"],accounts:["kind","name","status","created_at"],subscriptions:["plan_name","amount_minor","status","renewal_at","period_end"],invoices:["invoice_number","status","total_minor","paid_at"],payments:["provider","provider_transaction_ref","status","gross_minor","paid_at"],refunds:["provider_ref","status","amount_minor","created_at"],"webhook-events":["event_type","status","received_at","processed_at"],"reconciliation-exceptions":["category","status","created_at"] };
const filterable: Record<Resource, string[]> = { plans:["name","code","status"],"plan-versions":["plan_name","interval"],features:["key","type","period"],grants:["plan_name"],accounts:["kind","name","status"],subscriptions:["plan_name","status"],invoices:["invoice_number","status"],payments:["provider_transaction_ref","status"],refunds:["provider_ref","status"],"webhook-events":["event_type","status"],"reconciliation-exceptions":["category","status"] };

export function BillingResource({ resource }: { resource: Resource }) {
  const definition = definitions[resource];
  const [selected, setSelected] = useState<Row | null>(null);
  const [grantAccount, setGrantAccount] = useState<Row | null>(null);
  const [planVersions, setPlanVersions] = useState<PlanVersion[]>([]);
  const [selectedVersion, setSelectedVersion] = useState("");
  const [amount, setAmount] = useState("");
  const [interval, setInterval] = useState("month");
  const [features, setFeatures] = useState("{}");
  const [reason, setReason] = useState("");
  const [feedback, setFeedback] = useState("");
  const [pending, setPending] = useState(false);
  const [revision, setRevision] = useState(0);
  const [search, setSearch] = useState("");
  const load = useCallback(async (request: GridRequest, signal: AbortSignal): Promise<GridPage<Row>> => {
    const params = new URLSearchParams({ page: String(request.page), per_page: String(request.perPage) });
    if (request.sort[0]?.sort) { params.set("sort", request.sort[0].field); params.set("direction", request.sort[0].sort); }
    if (search.trim()) params.set("q", search.trim().slice(0,120));
    const filter = request.filter.items[0];
    if (filter?.value != null) { params.set("filter_field", filter.field); params.set("filter_value", String(filter.value).slice(0,120)); }
    const response = await api<{ data: Row[]; pagination: { total?: number | null; has_more?: boolean } }>(`/admin/billing/${resource}?${params}`, { signal });
    return { rows: response.data, total: response.pagination.total, hasNextPage: response.pagination.has_more };
  }, [resource, search]);
  const columns: GridColDef<Row>[] = definition.fields.map(([field, headerName, width]) => ({ field, headerName: headerName.replace(" (centavos)", " (₱)"), width, sortable: sortable[resource].includes(field), filterable: filterable[resource].includes(field), valueFormatter: (value: unknown) => value == null ? "—" : field.endsWith("_minor") && (typeof value === "number" || typeof value === "string") ? moneyLabel(value) : typeof value === "object" ? JSON.stringify(value) : String(value) }));
  if (resource === "plans") columns.push({ field: "actions", headerName: "Price", width: 125, sortable: false, filterable: false, renderCell: (params: GridRenderCellParams<Row>) => <Button onClick={() => { setSelected(params.row); setAmount(minorToPeso(params.row.amount_minor ?? 0)); setInterval(params.row.interval ?? "month"); setFeatures(typeof params.row.features === "string" ? params.row.features : JSON.stringify(params.row.features ?? {}, null, 2)); }}>Publish price</Button> });
  if (resource === "accounts") columns.push({ field: "grant_action", headerName: "Entitlements", width: 150, sortable: false, filterable: false, renderCell: (params: GridRenderCellParams<Row>) => <Button onClick={() => { setGrantAccount(params.row); setSelectedVersion(""); setReason(""); void api<{data:PlanVersion[]}>("/admin/billing/plan-versions?per_page=100").then(result => setPlanVersions(result.data)).catch(cause => setFeedback(errorMessage(cause))); }}>Grant access</Button> });
  if (resource === "grants") columns.push({ field: "actions", headerName: "Actions", width: 120, sortable: false, filterable: false, renderCell: (params: GridRenderCellParams<Row>) => <Button disabled={Boolean(params.row.revoked_at)} onClick={() => { const reason = window.prompt("Reason for revoking this grant (at least 5 characters):"); if (reason && reason.trim().length >= 5) void api(`/admin/billing/grants/${params.row.id}`, {method:"DELETE", body:JSON.stringify({reason})}).then(() => { setFeedback("Entitlement grant revoked."); setRevision(value => value + 1); }).catch(cause => setFeedback(errorMessage(cause))); }}>Revoke</Button> });
  async function savePrice() {
    if (!selected?.plan_id) return;
    setPending(true); setFeedback("");
    try {
      const parsed = JSON.parse(features) as Record<string, unknown>;
      const amountMinor = pesoToMinor(amount);
      if (amountMinor === null) throw new Error("Enter a price in pesos.");
      await api(`/admin/billing/plans/${selected.plan_id}/price`, { method: "POST", body: JSON.stringify({ interval, amount_minor: amountMinor, features: parsed, reason }) });
      setFeedback("A new immutable price version was published."); setSelected(null); setRevision(value => value + 1);
    } catch (cause) { setFeedback(errorMessage(cause)); }
    finally { setPending(false); }
  }
  async function saveGrant() {
    if (!grantAccount || !selectedVersion) return;
    setPending(true); setFeedback("");
    try { await api(`/admin/billing/accounts/${grantAccount.id}/grants`, {method:"POST", body:JSON.stringify({plan_version_id:selectedVersion,reason})}); setFeedback("Complimentary access was granted and audited."); setGrantAccount(null); setRevision(value => value + 1); }
    catch (cause) { setFeedback(errorMessage(cause)); }
    finally { setPending(false); }
  }
  return <Box><Typography component="h1" variant="h1" gutterBottom>{definition.title}</Typography>{feedback && <Alert sx={{ mb: 2 }} severity={feedback.includes("published") || feedback.includes("granted") || feedback.includes("revoked") ? "success" : "error"}>{feedback}</Alert>}<TextField label="Search" size="small" value={search} onChange={event => setSearch(event.target.value)} sx={{ my: 2, minWidth: 300 }} slotProps={{ htmlInput: { maxLength: 120 } }} /><ServerGrid key={`billing-${resource}-${revision}`} resource={`billing-${resource}`} columns={columns} allowedFields={filterable[resource]} load={load} />
    <Dialog open={!!selected} onClose={() => setSelected(null)} fullWidth maxWidth="sm"><DialogTitle>Publish a new plan price</DialogTitle><DialogContent><Stack spacing={2} sx={{ pt: 1 }}><Typography>Existing subscriptions and invoices keep their published price version.</Typography><TextField select label="Billing interval" slotProps={{select:{native:true}}} value={interval} onChange={event => setInterval(event.target.value)}><option value="month">Monthly</option><option value="year">Annual</option></TextField><TextField type="number" label="Price in PHP" value={amount} onChange={event => setAmount(event.target.value)} slotProps={{htmlInput:{min:0,step:"0.01"}}} /><TextField multiline minRows={5} label="Feature entitlement JSON" value={features} onChange={event => setFeatures(event.target.value)} /><TextField required multiline label="Administrative reason" value={reason} onChange={event => setReason(event.target.value)} slotProps={{htmlInput:{maxLength:500}}} /></Stack></DialogContent><DialogActions><Button onClick={() => setSelected(null)}>Close</Button><Button disabled={pending || reason.trim().length < 5} onClick={() => void savePrice()}>Publish version</Button></DialogActions></Dialog>
    <Dialog open={!!grantAccount} onClose={() => setGrantAccount(null)} fullWidth maxWidth="sm"><DialogTitle>Grant complimentary access</DialogTitle><DialogContent><Stack spacing={2} sx={{pt:1}}><Typography>This changes entitlements only. It does not create a payment, invoice, or transaction.</Typography><TextField select label="Plan version" slotProps={{select:{native:true}}} value={selectedVersion} onChange={event=>setSelectedVersion(event.target.value)}><option value="" disabled>Select a plan version</option>{planVersions.map(version=><option key={version.id} value={version.id}>{version.plan_name} · {version.interval} · v{version.version}</option>)}</TextField><TextField required multiline label="Administrative reason" value={reason} onChange={event=>setReason(event.target.value)} slotProps={{htmlInput:{maxLength:500}}}/></Stack></DialogContent><DialogActions><Button onClick={()=>setGrantAccount(null)}>Close</Button><Button disabled={pending||!selectedVersion||reason.trim().length<5} onClick={()=>void saveGrant()}>Grant access</Button></DialogActions></Dialog>
  </Box>;
}
