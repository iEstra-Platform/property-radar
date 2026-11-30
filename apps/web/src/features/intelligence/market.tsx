"use client";

import { useMemo, useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import type { CursorPage } from "@propertyradar/shared-types";
import { Button } from "../../components/atoms";

type Lookup = { id: string; name: string; level?: string; category?: string };
type MarketPoint = {
  period: string;
  listing_count: number;
  new_listing_count: number;
  price_reduction_count: number;
  median_asking_price_minor: number | null;
  median_price_per_sqm_minor: number | null;
};
type MarketResponse = { data: MarketPoint[]; source: string; notice: string };
const php = (value: number | null) => value === null ? "Unknown" : `PHP ${(value / 100).toLocaleString("en-PH", { maximumFractionDigits: 0 })}`;

export function MarketIntelligence() {
  const [cityQuery, setCityQuery] = useState("");
  const [typeQuery, setTypeQuery] = useState("");
  const [city, setCity] = useState("");
  const [propertyType, setPropertyType] = useState("");
  const [transaction, setTransaction] = useState<"sale" | "rent">("sale");
  const [from, setFrom] = useState(() => new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10));
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10));
  const [submitted, setSubmitted] = useState("");
  const cityUrl = useMemo(() => `/catalog/lookups/locations?level=city${cityQuery ? `&q=${encodeURIComponent(cityQuery)}` : ""}`, [cityQuery]);
  const typeUrl = useMemo(() => `/catalog/lookups/types${typeQuery ? `?q=${encodeURIComponent(typeQuery)}` : ""}`, [typeQuery]);
  const cities = useApiData<CursorPage<Lookup>>(cityUrl);
  const types = useApiData<CursorPage<Lookup>>(typeUrl);
  const result = useApiData<{ data: MarketResponse }>(submitted || null);

  function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!city || !propertyType) return;
    const params = new URLSearchParams({ from, to, city, type: propertyType, transaction, resolution: "day" });
    setSubmitted(`/intelligence/market?${params.toString()}`);
  }

  return (
    <section className="property-detail">
      <p className="eyebrow">PROPERTY INTELLIGENCE</p>
      <h1>Market activity</h1>
      <p>Daily active asking-price snapshots by city and property type. These are listing prices, not completed transactions.</p>
      <form className="form-grid" onSubmit={submit}>
        <label>Search city<input value={cityQuery} onChange={(event) => setCityQuery(event.target.value)} maxLength={120} placeholder="Cebu City" /></label>
        <label>City<select required value={city} onChange={(event) => setCity(event.target.value)}><option value="">Choose a city</option>{cities.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
        <label>Search property type<input value={typeQuery} onChange={(event) => setTypeQuery(event.target.value)} maxLength={120} placeholder="Condominium" /></label>
        <label>Property type<select required value={propertyType} onChange={(event) => setPropertyType(event.target.value)}><option value="">Choose a type</option>{types.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
        <label>Transaction<select value={transaction} onChange={(event) => setTransaction(event.target.value as "sale" | "rent")}><option value="sale">For sale</option><option value="rent">For rent</option></select></label>
        <label>From<input required type="date" value={from} onChange={(event) => setFrom(event.target.value)} /></label>
        <label>To<input required type="date" value={to} onChange={(event) => setTo(event.target.value)} /></label>
        <Button>View market activity</Button>
      </form>
      {result.error && <p role="alert">{result.error}</p>}
      {result.data && (
        <section aria-live="polite">
          <p>{result.data.data.notice}</p>
          <div className="table-scroll">
            <table>
              <thead><tr><th>Date</th><th>Active listings</th><th>New listings</th><th>Price reductions</th><th>Median asking price</th><th>Median price/m²</th></tr></thead>
              <tbody>{result.data.data.data.map((point) => <tr key={point.period}><td>{point.period}</td><td>{point.listing_count}</td><td>{point.new_listing_count}</td><td>{point.price_reduction_count}</td><td>{php(point.median_asking_price_minor)}</td><td>{php(point.median_price_per_sqm_minor)}</td></tr>)}</tbody>
            </table>
          </div>
          {result.data.data.data.length === 0 && <p>No market snapshots exist for this period and selection.</p>}
        </section>
      )}
      {result.ready && !submitted && <p>Choose a city, property type and bounded date range to view available summaries.</p>}
      <p className="muted">{result.data?.data.source ?? "Summaries refresh asynchronously each day. No estimate is shown for missing observations."}</p>
    </section>
  );
}
