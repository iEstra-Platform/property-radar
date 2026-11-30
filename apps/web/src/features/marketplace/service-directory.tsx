"use client";
import { useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import type { CursorPage } from "@propertyradar/shared-types";
import { Button, Input } from "../../components/atoms";
type Provider = { id: string; display_name: string; slug: string; description: string | null; website_url: string | null; service_areas: string[]; categories: string[] };
export function ServiceDirectory() {
  const [query, setQuery] = useState(""); const [term, setTerm] = useState(""); const [cursor, setCursor] = useState("");
  const result = useApiData<CursorPage<Provider>>(`/marketplace/service-providers?per_page=24${term ? `&q=${encodeURIComponent(term)}` : ""}${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`);
  return <section className="service-directory"><p className="eyebrow">PROPERTY SERVICES</p><h1>Find property services</h1><p>Service providers appear here after business verification and profile review.</p>
    <form className="service-search" onSubmit={(event) => { event.preventDefault(); setTerm(query.trim()); setCursor(""); }}><label htmlFor="service-search">Search providers</label><Input id="service-search" value={query} maxLength={120} onChange={(event) => setQuery(event.target.value)} /><Button type="submit">Search</Button></form>
    {!result.ready ? <p role="status">Loading service providers…</p> : result.error ? <p role="alert">{result.error}</p> : result.data?.data.length ? <div className="service-provider-list">{result.data.data.map((provider) => <article key={provider.id}><h2>{provider.display_name}</h2>{provider.description && <p>{provider.description}</p>}<p>{provider.categories.join(" · ") || "Category not specified"}</p><p>Service area: {provider.service_areas.join(", ") || "Not specified"}</p>{provider.website_url && <a href={provider.website_url} target="_blank" rel="noopener noreferrer">Visit provider website</a>}</article>)}</div> : <p className="empty-state">No verified service provider profiles are available yet.</p>}
    {result.data?.pagination.next_cursor && <Button type="button" onClick={() => setCursor(result.data!.pagination.next_cursor!)}>Load more</Button>}
  </section>;
}
