"use client";

import { useEffect, useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { Button } from "../../components/atoms";

type Plan = { plan_id: string; price_id: string; code: string; name: string; description: string; interval: "month" | "year"; currency: "PHP"; amount_minor: number; features: Record<string, boolean | number> };
type AccountSummary = { account: { id: string; kind: string; name: string | null }; subscription: null | { public_id: string; status: string; period_end: string | null; renewal_at: string | null; cancel_at: string | null; plan_name: string; interval: string; amount_minor: number; currency: string; features: Record<string, boolean | number> } };
const money = (amount: number, currency = "PHP") => new Intl.NumberFormat("en-PH", { style: "currency", currency, minimumFractionDigits: 2 }).format(amount / 100);

export function BillingPortal({ view }: { view: "pricing" | "subscription" | "invoices" | "payments" }) {
  const [plans, setPlans] = useState<Plan[]>([]);
  const [summary, setSummary] = useState<AccountSummary | null>(null);
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [demoAvailable, setDemoAvailable] = useState(false);
  const [demoCheckout, setDemoCheckout] = useState<{ attempt: string; invoice_number: string; amount_minor: number; currency: string } | null>(null);
  useEffect(() => {
    let active = true;
    const task = async () => {
      try {
        if (view === "pricing") {
          const response = await api<{ data: { data: Plan[] } }>("/billing/plans");
          if (active) setPlans(response.data.data);
        } else if (view === "subscription") {
          const response = await api<{ data: AccountSummary }>("/billing/account");
          if (active) setSummary(response.data);
        } else {
          const response = await api<{ data: Array<Record<string, unknown>>; pagination: { next_cursor: string | null } }>(`/billing/${view}?per_page=25`);
          if (active) setRows(response.data);
        }
      } catch (reason) { if (active) setError(errorMessage(reason)); }
    };
    void task();
    if (view === "pricing") {
      void api<{ data: { available: boolean; pending_checkout: { attempt: string; invoice_number: string; amount_minor: number; currency: string } | null } }>("/billing/demo/availability").then(response => { if (active) { setDemoAvailable(response.data.available); setDemoCheckout(response.data.pending_checkout); } }).catch(() => { if (active) setDemoAvailable(false); });
    }
    return () => { active = false; };
  }, [view]);

  async function subscribe(priceId: string) {
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await api<{ data: { checkout_url: string; message: string } }>("/billing/checkout", { method: "POST", body: JSON.stringify({ price_id: priceId }) });
      window.location.assign(response.data.checkout_url);
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function startDemo(priceId: string) {
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await api<{ data: { attempt: string; invoice_number: string; amount_minor: number; currency: string } }>("/billing/demo/checkout", { method: "POST", body: JSON.stringify({ price_id: priceId }) });
      setDemoCheckout(response.data);
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function demoOutcome(outcome: "success" | "failure" | "pending" | "cancelled") {
    if (!demoCheckout) return;
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await api<{ data: { status: string } }>(`/billing/demo/checkout/${demoCheckout.attempt}`, { method: "POST", body: JSON.stringify({ outcome }) });
      setNotice(`Demo payment status: ${response.data.status}.`);
      if (outcome !== "pending") setDemoCheckout(null);
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function cancel() {
    const reason = window.prompt("Tell us why you are cancelling. This helps us improve.");
    if (!reason || reason.trim().length < 5) return;
    setBusy(true); setError(""); setNotice("");
    try {
      await api("/billing/subscription/cancel", { method: "POST", body: JSON.stringify({ reason }) });
      setNotice("Your cancellation request was recorded.");
      const response = await api<{ data: AccountSummary }>("/billing/account"); setSummary(response.data);
    } catch (cause) { setError(errorMessage(cause)); }
    finally { setBusy(false); }
  }

  const title = view === "pricing" ? "Plans and pricing" : view === "subscription" ? "Your subscription" : view === "invoices" ? "Billing history" : "Payment history";
  return <section className="account-panel">
    <p className="eyebrow">BILLING</p><h1>{title}</h1>
    {error && <p role="alert">{error}</p>}{notice && <p role="status">{notice}</p>}
    {view === "pricing" && demoAvailable && <div><h2>Local demo payment</h2><p>Demo payment — no real money will be charged. Available only for registered local demo accounts.</p>{demoCheckout && <div><p>{demoCheckout.invoice_number}: {money(demoCheckout.amount_minor, demoCheckout.currency)}</p>{(["success", "failure", "pending", "cancelled"] as const).map(outcome => <Button key={outcome} disabled={busy} onClick={() => void demoOutcome(outcome)}>{outcome === "success" ? "Simulate success" : outcome === "failure" ? "Simulate failure" : outcome === "pending" ? "Keep pending" : "Cancel demo payment"}</Button>)}</div>}</div>}
    {view === "pricing" && <><p>Prices are shown in PHP. Payment availability depends on provider configuration. Your plan activates after payment is confirmed; automatic renewal is not enabled.</p><div className="property-grid">{plans.map(plan => <article className="property-card" key={plan.price_id}><h2>{plan.name}</h2><p>{plan.description}</p><strong>{money(plan.amount_minor)} / {plan.interval === "month" ? "month" : "year"}</strong><ul>{Object.entries(plan.features).slice(0, 6).map(([key, value]) => <li key={key}>{key.replaceAll(".", " ")}: {typeof value === "boolean" ? value ? "Included" : "Not included" : value}</li>)}</ul><Button disabled={busy || plan.amount_minor === 0} onClick={() => void subscribe(plan.price_id)}>{plan.amount_minor === 0 ? "Free plan" : "Choose plan"}</Button>{demoAvailable && plan.amount_minor > 0 && <Button disabled={busy || demoCheckout !== null} onClick={() => void startDemo(plan.price_id)}>Try demo checkout</Button>}</article>)}</div></>}
    {view === "subscription" && (summary ? <>{summary.subscription ? <><h2>Current plan: {summary.subscription.plan_name}</h2><dl className="detail-facts"><div><dt>Status</dt><dd>{summary.subscription.status.replaceAll("_", " ")}</dd></div><div><dt>Access until</dt><dd>{summary.subscription.period_end ? new Date(summary.subscription.period_end).toLocaleDateString("en-PH") : "Not specified"}</dd></div><div><dt>Plan price</dt><dd>{money(summary.subscription.amount_minor, summary.subscription.currency)} / {summary.subscription.interval}</dd></div></dl><p>Automatic renewal is not enabled for this checkout. We will not charge a saved payment method.</p>{summary.subscription.status === "active" && <Button disabled={busy} onClick={() => void cancel()}>Cancel plan</Button>}</> : <><p>You do not have an active paid subscription.</p><a href="/pricing">Compare plans</a></>}</> : <p>Loading subscription…</p>)}
    {(view === "invoices" || view === "payments") && (rows.length ? <div className="table-scroll"><table><thead><tr>{Object.keys(rows[0] ?? {}).filter(key => key !== "id").map(key => <th key={key}>{key.replaceAll("_", " ")}</th>)}</tr></thead><tbody>{rows.map((row, index) => <tr key={String(row.id ?? index)}>{Object.entries(row).filter(([key]) => key !== "id").map(([key,value]) => <td key={key}>{key.endsWith("_minor") && typeof value === "number" ? money(value) : value == null ? "—" : String(value)}</td>)}</tr>)}</tbody></table></div> : <p>No {view === "invoices" ? "invoices" : "payments"} recorded.</p>)}
  </section>;
}
