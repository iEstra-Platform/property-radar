"use client";

import { useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import { Button } from "../../components/atoms";

type SavedSearch = {
  id: string;
  name: string;
  application: "property" | "condo";
  filters: Record<string, string | number | boolean>;
  alert_frequency: "immediate" | "daily" | "weekly" | "off";
  active: boolean;
  created_at: string;
};

export function SavedSearches() {
  const [feedback, setFeedback] = useState("");
  const [name, setName] = useState("");
  const [application, setApplication] = useState<"property" | "condo">("property");
  const [maximumPrice, setMaximumPrice] = useState("");
  const [frequency, setFrequency] = useState<SavedSearch["alert_frequency"]>("daily");
  const [busy, setBusy] = useState(false);
  const data = useApiData<{ data: SavedSearch[] }>("/intelligence/saved-searches");
  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setFeedback("");
    try {
      const price = maximumPrice ? Math.round(Number(maximumPrice) * 100) : undefined;
      await api("/intelligence/saved-searches", {
        method: "POST",
        body: JSON.stringify({
          name,
          application,
          filters: price === undefined ? {} : { max_price: price },
          alert_frequency: frequency,
        }),
      });
      setFeedback("Search saved.");
      setName("");
      setMaximumPrice("");
      data.reload();
    } catch (error) {
      setFeedback(errorMessage(error));
    } finally {
      setBusy(false);
    }
  }
  return (
    <section className="account-panel">
      <h1>Saved searches</h1>
      <p>Saved filters and their alert frequency. Delivery is subject to your account preferences and entitlement.</p>
      {data.error && <p role="alert">{data.error}</p>}
      {feedback && <p role="status">{feedback}</p>}
      <form className="form-grid" onSubmit={create}>
        <label>Search name<input required maxLength={120} value={name} onChange={(event) => setName(event.target.value)} /></label>
        <label>Application<select value={application} onChange={(event) => setApplication(event.target.value as "property" | "condo")}><option value="property">iestra Properties</option><option value="condo">iestra Condos</option></select></label>
        <label>Maximum asking price (PHP)<input inputMode="decimal" type="number" min="0" step="0.01" value={maximumPrice} onChange={(event) => setMaximumPrice(event.target.value)} /></label>
        <label>Alert frequency<select value={frequency} onChange={(event) => setFrequency(event.target.value as SavedSearch["alert_frequency"])}><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="off">Off</option></select></label>
        <Button disabled={busy}>{busy ? "Saving…" : "Save search"}</Button>
      </form>
      {!data.error && data.data?.data.length === 0 && <p>No saved searches yet.</p>}
      <ul className="organization-list">
        {data.data?.data.map((search) => (
          <li key={search.id}>
            <h2>{search.name}</h2>
            <p>{search.application === "condo" ? "iestra Condos" : "iestra Properties"} · {search.alert_frequency === "off" ? "Alerts off" : `${search.alert_frequency} alerts`}</p>
            <pre>{JSON.stringify(search.filters, null, 2)}</pre>
            <Button onClick={async () => {
              try {
                await api(`/intelligence/saved-searches/${search.id}`, { method: "DELETE" });
                setFeedback("Saved search removed.");
                data.reload();
              } catch (error) { setFeedback(errorMessage(error)); }
            }}>Remove saved search</Button>
          </li>
        ))}
      </ul>
    </section>
  );
}
