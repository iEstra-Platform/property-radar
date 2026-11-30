"use client";
import { useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import type { CursorPage } from "@propertyradar/shared-types";
import { Button, Input } from "../../components/atoms";
type Organization = { id: string; name: string; type: string; verification_status: string };
type Profile = { display_name: string; slug: string; description: string | null; website_url: string | null; categories: string[]; service_areas: string[]; status: string };
type Inquiry = { id: string; status: string; created_at: string; listing_title: string; listing_id: string };
type InquiryDetails = Inquiry & { message: string; buyer_name: string; buyer_email: string; consent_text: string; consent_version: string; consented_at: string };
export function BusinessPortal() {
  const organizations = useApiData<CursorPage<Organization>>("/organizations");
  const [organization, setOrganization] = useState(""); const [notice, setNotice] = useState(""); const [error, setError] = useState(""); const [busy, setBusy] = useState(false); const [detailsId, setDetailsId] = useState(""); const [status, setStatus] = useState("new"); const [cursor, setCursor] = useState("");
  const orgs = organizations.data?.data.filter((item) => ["brokerage", "developer", "service-provider"].includes(item.type)) ?? [];
  const selected = orgs.find((item) => item.id === organization) ?? orgs[0];
  const base = selected ? `/organizations/${selected.id}/portal` : null;
  const profile = useApiData<{ data: { profile: Profile | null; organization: Organization } }>(base ? `${base}/profile` : null);
  const inquiries = useApiData<CursorPage<Inquiry>>(base ? `${base}/inquiries?per_page=25${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}` : null);
  const inquiry = useApiData<{ data: InquiryDetails }>(base && detailsId ? `${base}/inquiries/${detailsId}` : null);
  const listings = useApiData<CursorPage<{ id: string; title: string; status: string; transaction_type: string; asking_price_minor: number | null; created_at: string }>>(base && selected?.type === "brokerage" ? `${base}/listings?per_page=25` : null);
  const initial = profile.data?.data.profile;
  async function saveProfile(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!selected) return; const form = new FormData(event.currentTarget); setBusy(true); setError(""); setNotice("");
    try { await api(`/organizations/${selected.id}/portal/profile`, { method: "PUT", body: JSON.stringify({ display_name: form.get("display_name"), slug: form.get("slug"), description: form.get("description"), website_url: form.get("website_url") || null, categories: String(form.get("categories") ?? "").split(",").map((part) => part.trim()).filter(Boolean), service_areas: String(form.get("service_areas") ?? "").split(",").map((part) => part.trim()).filter(Boolean), reason: form.get("reason") }) }); setNotice("Profile saved and sent for review."); profile.reload(); }
    catch (reason) { setError(errorMessage(reason)); } finally { setBusy(false); }
  }
  async function updateInquiry(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (!selected || !detailsId) return; const form = new FormData(event.currentTarget); setBusy(true); setError("");
    try { await api(`/organizations/${selected.id}/portal/inquiries/${detailsId}`, { method: "PATCH", body: JSON.stringify({ status: form.get("status"), reason: form.get("reason") }) }); setNotice("Inquiry status updated."); setDetailsId(""); inquiries.reload(); }
    catch (reason) { setError(errorMessage(reason)); } finally { setBusy(false); }
  }
  return <section className="business-portal"><p className="eyebrow">BUSINESS ACCOUNT</p><h1>Business portal</h1><p>Manage your business profile, broker listing overview and consented customer inquiries.</p>
    {!organizations.ready ? <p role="status">Loading organizations…</p> : organizations.error ? <p role="alert">{organizations.error}</p> : orgs.length === 0 ? <p>No business organizations are available. Create a brokerage, developer or service provider organization first.</p> : <>
      <label htmlFor="business-organization">Organization</label><select className="control" id="business-organization" value={selected?.id} onChange={(event) => { setOrganization(event.target.value); setDetailsId(""); setCursor(""); }}><option value="">Select an organization</option>{orgs.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.type.replaceAll("-", " ")}</option>)}</select>
      {selected && <><p>{selected.verification_status.replaceAll("_", " ")} · Public business profiles are only listed after administrator review and organization verification.</p>
        <section className="business-profile-panel"><h2>Business profile</h2>{profile.error && <p role="alert">{profile.error}</p>}{initial ? <form onSubmit={(event) => void saveProfile(event)}><label>Public display name<Input name="display_name" required maxLength={180} defaultValue={initial.display_name} /></label><label>Public URL slug<Input name="slug" required maxLength={220} pattern="[a-z0-9]+(-[a-z0-9]+)*" defaultValue={initial.slug} /></label><label>Description<textarea className="control" name="description" maxLength={6000} defaultValue={initial.description ?? ""} /></label><label>Website (HTTPS)<Input name="website_url" type="url" defaultValue={initial.website_url ?? ""} /></label><label>Categories (comma separated)<Input name="categories" defaultValue={initial.categories.join(", ")} /></label><label>Service areas (comma separated)<Input name="service_areas" defaultValue={initial.service_areas.join(", ")} /></label><label>Reason for changes<Input name="reason" required minLength={5} maxLength={500} /></label><Button disabled={busy}>Save and submit for review</Button><p>Profile status: {initial.status.replaceAll("_", " ")}</p></form> : <p>{profile.ready ? "Start your business profile by entering your public name and service information." : "Loading profile…"}</p>}</section>
        {selected.type === "brokerage" && <section className="business-profile-panel"><h2>Your organization listings</h2>{listings.error ? <p role="alert">{listings.error}</p> : listings.data?.data.length ? <ul>{listings.data.data.map((listing) => <li key={listing.id}>{listing.title} · {listing.transaction_type} · {listing.status}</li>)}</ul> : <p>{listings.ready ? "No listings are linked to this organization yet." : "Loading listings…"}</p>}</section>}
        <section className="business-profile-panel"><h2>Customer inquiries</h2>{inquiries.error ? <p role="alert">{inquiries.error}</p> : inquiries.data?.data.length ? <><ul>{inquiries.data.data.map((item) => <li key={item.id}><button type="button" className="inquiry-open" onClick={() => setDetailsId(item.id)}>{item.listing_title} · {item.status} · {new Date(item.created_at).toLocaleDateString("en-PH")}</button></li>)}</ul>{inquiries.data.pagination.next_cursor && <Button type="button" onClick={() => setCursor(inquiries.data!.pagination.next_cursor!)}>Next inquiries</Button>}</> : <p>{inquiries.ready ? "No inquiries have been received." : "Loading inquiries…"}</p>}
          {detailsId && <article className="inquiry-detail">{inquiry.error ? <p role="alert">{inquiry.error}</p> : !inquiry.data ? <p role="status">Loading inquiry…</p> : <><h3>{inquiry.data.data.listing_title}</h3><p>{inquiry.data.data.message}</p><p>Buyer: {inquiry.data.data.buyer_name} · <a href={`mailto:${inquiry.data.data.buyer_email}`}>{inquiry.data.data.buyer_email}</a></p><small>Consent recorded {new Date(inquiry.data.data.consented_at).toLocaleString("en-PH")} · {inquiry.data.data.consent_version}</small><form onSubmit={(event) => void updateInquiry(event)}><label>Status<select className="control" name="status" defaultValue="in_progress"><option value="in_progress">In progress</option><option value="responded">Responded</option><option value="closed">Closed</option><option value="spam">Spam</option></select></label><label>Reason for status change<Input name="reason" required minLength={5} maxLength={500} /></label><Button disabled={busy}>Update inquiry</Button><Button type="button" onClick={() => setDetailsId("")}>Close details</Button></form></>}</article>}
        </section>
      </>}
    </>}{notice && <p role="status">{notice}</p>}{error && <p role="alert">{error}</p>}
  </section>;
}
