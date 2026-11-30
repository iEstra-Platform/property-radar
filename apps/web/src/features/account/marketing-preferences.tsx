"use client";
import { useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import { Button, Checkbox } from "../../components/atoms";
type Category = "property_newsletter" | "new_projects" | "price_changes" | "market_reports";
type State = Record<Category, { subscribed: boolean; consented_at: string | null }>;
const categories: [Category, string][] = [["property_newsletter", "Property newsletter"], ["new_projects", "New condominium projects"], ["price_changes", "Property price changes"], ["market_reports", "Market reports"]];
export function MarketingPreferences() {
  const result = useApiData<{ data: State }>("/account/marketing-consents"); const [draft, setDraft] = useState<Partial<Record<Category, boolean>>>({}); const [notice, setNotice] = useState(""); const [error, setError] = useState(""); const [busy, setBusy] = useState(false);
  const current = result.data?.data;
  async function save() {
    if (!current) return; setBusy(true); setError(""); setNotice("");
    try { await api("/account/marketing-consents", { method: "PUT", body: JSON.stringify({ consents: Object.fromEntries(categories.map(([key]) => [key, draft[key] ?? current[key].subscribed])), policy_version: "2026-12-01" }) }); setDraft({}); setNotice("Marketing preferences saved."); result.reload(); }
    catch (reason) { setError(errorMessage(reason)); } finally { setBusy(false); }
  }
  return <section className="account-panel"><h1>Email preferences</h1><p>Choose which optional updates you want to receive. You can withdraw consent at any time.</p>{!result.ready ? <p role="status">Loading preferences…</p> : result.error ? <p role="alert">{result.error}</p> : current && <fieldset className="consent-preferences"><legend>Optional email updates</legend>{categories.map(([key,label]) => <label key={key}><Checkbox checked={draft[key] ?? current[key].subscribed} onChange={(event) => setDraft((old) => ({ ...old, [key]: event.target.checked }))} />{label}{current[key].consented_at && <small> · {current[key].subscribed ? "Subscribed" : "Unsubscribed"}</small>}</label>)}<Button type="button" disabled={busy} onClick={() => void save()}>Save preferences</Button></fieldset>}{notice && <p role="status">{notice}</p>}{error && <p role="alert">{error}</p>}</section>;
}
