"use client";
import { useState } from "react";
import Image from "next/image";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData, useSession } from "@propertyradar/api-client/react";
import { moneyLabel } from "@propertyradar/validation";
import type {
  ApiSuccess,
  CursorPage,
  PropertyDetail,
  PropertyMedia,
  PropertyListing,
} from "@propertyradar/shared-types";
import { Button, Checkbox } from "../../components/atoms";
import { RequestForm } from "../account/request-form";
function checked(value: string | null): string {
  return value
    ? new Intl.DateTimeFormat("en-PH", {
        timeZone: "Asia/Manila",
        dateStyle: "medium",
        timeStyle: "short",
      }).format(new Date(value))
    : "Unknown";
}
function Facts({
  rows,
}: {
  rows: [string, string | number | null | undefined][];
}) {
  return (
    <dl className="property-facts">
      {rows.map(([label, value]) => (
        <div key={label}>
          <dt>{label}</dt>
          <dd>{value == null || value === "" ? "Unknown" : value}</dd>
        </div>
      ))}
    </dl>
  );
}
export function PropertyDetails({ slug }: { slug: string }) {
  const params = useSearchParams();
  const listing = params.get("listing");
  const result = useApiData<
    ApiSuccess<PropertyDetail & { media_next_cursor?: string | null; inquiry_available?: boolean }>
  >(
    `/properties/${encodeURIComponent(slug)}${listing ? `?listing=${encodeURIComponent(listing)}` : ""}`,
  );
  if (!result.ready) return <p role="status">Loading property…</p>;
  if (!result.data)
    return (
      <section className="property-detail">
        <h1>Property unavailable</h1>
        <p role="alert">
          {result.error ??
            "There is no current published offer for this property."}
        </p>
        <Link href="/properties">Browse properties</Link>
      </section>
    );
  return (
    <PropertyContent key={result.data.data.id} property={result.data.data} />
  );
}
function PropertyContent({
  property: p,
}: {
  property: PropertyDetail & { media_next_cursor?: string | null; inquiry_available?: boolean };
}) {
  const session = useSession();
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const [extra, setExtra] = useState<PropertyMedia[]>([]);
  const [next, setNext] = useState(p.media_next_cursor ?? null);
  const [history, setHistory] = useState(false);
  const [inquiryText, setInquiryText] = useState("");
  const [inquiryConsent, setInquiryConsent] = useState(false);
  const signedIn =
    !!session.session?.authenticated &&
    !session.session.mfa_required &&
    !!session.session.email_verified;
  const [saved, setSaved] = useState<boolean | null>(null);
  const terms = p.auction ?? p.asset;
  return (
    <section className="property-detail">
      <nav aria-label="Property breadcrumb">
        <Link href="/properties">Browse properties</Link> / {p.city}
      </nav>
      <p className="eyebrow">
        {p.property_type} · {p.transaction_type}
      </p>
      <h1>{p.title}</h1>
      <p>{[p.barangay, p.city].filter(Boolean).join(", ")}</p>
      <p className="property-price">
        {moneyLabel(p.asking_price_minor)}
        {p.transaction_type === "rent"
          ? (p.rental_period ? ` / ${p.rental_period}` : " · Rental period unknown")
          : ""}
      </p>
      <p className="property-provenance">
        {p.status} · {p.source} · Last checked {checked(p.last_checked_at)}
      </p>
      <div className="property-gallery">
        {[...p.media, ...extra].map((media, index) => (
          <figure key={media.id}>
          <Image
            src={media.url}
            alt={media.alt}
            width={1200}
            height={800}
            sizes="(max-width:680px) 100vw, 50vw"
            unoptimized
            loading={index === 0 ? "eager" : "lazy"}
          />
          {media.alt.startsWith("Illustrative demo image") && <figcaption className="property-image-disclosure">{media.reuse_authorization ?? "Illustrative demo image"}</figcaption>}
          </figure>
        ))}
      </div>
      {p.media.length === 0 && (
        <p>Authorized property photography is not available.</p>
      )}
      {next && (
        <Button
          disabled={busy}
          onClick={async () => {
            setBusy(true);
            try {
              const page = await api<CursorPage<PropertyMedia>>(
                `/properties/${p.slug}/media?cursor=${encodeURIComponent(next)}`,
              );
              setExtra((old) => [...old, ...page.data]);
              setNext(page.pagination.next_cursor);
            } catch (error) {
              setFeedback(errorMessage(error));
            } finally {
              setBusy(false);
            }
          }}
        >
          More photos
        </Button>
      )}
      <div className="property-detail-layout">
        <div>
          <article>
            <h2>Property details</h2>
            <Facts
              rows={[
                ["Property type", p.property_type],
                ["Lot area", p.lot_area ? `${p.lot_area} m²` : null],
                ["Floor area", p.floor_area ? `${p.floor_area} m²` : null],
                ["Bedrooms", p.bedrooms],
                ["Bathrooms", p.bathrooms],
                [
                  "Occupancy",
                  p.asset?.occupancy_status?.replaceAll("_", " ") ?? "Unknown",
                ],
                ["Condition", p.asset?.property_condition],
                [
                  "Location precision",
                  p.coordinate_precision === "exact"
                    ? "Exact location authorized"
                    : p.coordinate_precision === "approximate"
                      ? "Approximate area"
                      : "Unknown",
                ],
              ]}
            />
            {p.description && (
              <p className="property-description">{p.description}</p>
            )}
            {p.features.length > 0 && (
              <ul>
                {p.features.map((feature) => (
                  <li key={feature.name}>
                    {feature.name}
                    {feature.value ? `: ${feature.value}` : ""}
                  </li>
                ))}
              </ul>
            )}
            {p.latitude != null && p.longitude != null && (
              <p>
                <a
                  href={`https://www.openstreetmap.org/?mlat=${p.latitude}&mlon=${p.longitude}#map=15/${p.latitude}/${p.longitude}`}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  View{" "}
                  {p.coordinate_precision === "exact"
                    ? "authorized"
                    : "approximate"}{" "}
                  location
                </a>
              </p>
            )}
          </article>
          {terms && (
            <article>
              <h2>
                {p.auction
                  ? "Auction information"
                  : "Acquired asset information"}
              </h2>
              <Facts
                rows={[
                  ["Bank or institution", terms.institution],
                  [
                    "Minimum bid",
                    p.auction ? moneyLabel(p.auction.minimum_bid_minor) : null,
                  ],
                  [
                    "Officially supplied appraised value",
                    terms.appraised_value_minor == null
                      ? "Unknown"
                      : moneyLabel(terms.appraised_value_minor),
                  ],
                  ["Payment terms", terms.payment_terms],
                  ["Known restrictions", terms.restrictions],
                ]}
              />
              {terms.appraisal_source_url && (
                <p>
                  <a
                    href={terms.appraisal_source_url}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Official valuation source
                  </a>
                </p>
              )}
              {terms.source_document_url && (
                <p>
                  <a
                    href={terms.source_document_url}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Source document
                  </a>
                </p>
              )}
              {p.auction?.schedules.map((schedule) => (
                <Facts
                  key={schedule.id ?? schedule.deadline_at}
                  rows={[
                    ["Auction deadline", checked(schedule.deadline_at)],
                    ["Auction starts", checked(schedule.starts_at)],
                    ["Venue", schedule.venue],
                  ]}
                />
              ))}
            </article>
          )}
          {p.distressed && (
            <article>
              <h2>Distressed sale evidence</h2>
              {p.distress_evidence_url && (
                <a
                  href={p.distress_evidence_url}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  Review the supporting source
                </a>
              )}
            </article>
          )}
          <article>
            <h2>Price history</h2>
            <p>
              Recorded asking prices do not confirm a completed sale or
              valuation.
            </p>
            {history ? (
              <PriceHistory id={p.id} />
            ) : (
              <Button onClick={() => setHistory(true)}>
                View price history
              </Button>
            )}
          </article>
          <article>
            <h2>Other published offers for this property</h2>
            <Offers slug={p.slug} current={p.id} />
          </article>
        </div>
        <aside>
          <section>
            <h2>Check the source</h2>
            <p>
              Availability, title, occupancy and legal restrictions may change.
              Confirm unknown information directly with the institution or
              authorized representative.
            </p>
            <p>
              <a
                href={p.original_url}
                target="_blank"
                rel="noopener noreferrer"
              >
                View original listing at {p.source}
              </a>
            </p>
            <Facts
              rows={[
                ["Last checked", checked(p.last_checked_at)],
                ["Listing expires", checked(p.expires_at)],
              ]}
            />
          </section>
          <section>
            <h2>Contact</h2>
            {p.contact ? (
              <>
                <p>{p.contact.name ?? "Name unknown"}</p>
                {p.contact.email && (
                  <p>
                    <a href={`mailto:${p.contact.email}`}>{p.contact.email}</a>
                  </p>
                )}
                {p.contact.phone && (
                  <p>
                    <a href={`tel:${p.contact.phone}`}>{p.contact.phone}</a>
                  </p>
                )}
              </>
            ) : (
              <p>
                No contact information is authorized for publication. Use the
                original source.
              </p>
            )}
          </section>
          {p.inquiry_available && <section aria-labelledby="property-inquiry-heading">
            <h2 id="property-inquiry-heading">Ask about this listing</h2>
            {signedIn ? <form onSubmit={async (event) => {
              event.preventDefault(); setBusy(true);
              try {
                await api(`/properties/listings/${p.id}/inquiries`, { method: "POST", body: JSON.stringify({ message: inquiryText, consent: inquiryConsent }) });
                setInquiryText(""); setInquiryConsent(false); setFeedback("Your inquiry was sent to the listing contact.");
              } catch (error) { setFeedback(errorMessage(error)); } finally { setBusy(false); }
            }}>
              <label htmlFor="listing-inquiry-message">Your message</label>
              <textarea id="listing-inquiry-message" className="control" required minLength={10} maxLength={3000} value={inquiryText} onChange={(event) => setInquiryText(event.target.value)} />
              <label className="inquiry-consent"><Checkbox checked={inquiryConsent} onChange={(event) => setInquiryConsent(event.target.checked)} required /><span>I agree that iestra may share my account name, email address, and inquiry with the individual responsible for this listing so they can respond.</span></label>
              <Button type="submit" disabled={busy || !inquiryConsent}>Send inquiry</Button>
            </form> : <p><Link href={`/login?returnTo=${encodeURIComponent(`/properties/${p.slug}?listing=${p.id}`)}`}>Sign in with a verified email</Link> to contact this listing.</p>}
          </section>}
          <section>
            <h2>Save and compare</h2>
            {signedIn ? (
              <>
                <Button
                  disabled={busy}
                  onClick={async () => {
                    setBusy(true);
                    try {
                      await api(`/properties/${p.property_id}/save`, {
                        method: "POST",
                        body: JSON.stringify({ saved: saved !== true }),
                      });
                      setSaved(saved !== true);
                      setFeedback(
                        saved
                          ? "Property removed from saved properties."
                          : "Property saved.",
                      );
                    } catch (error) {
                      setFeedback(errorMessage(error));
                    } finally {
                      setBusy(false);
                    }
                  }}
                >
                  {saved ? "Remove saved property" : "Save property"}
                </Button>
                <p>
                  <Link href="/account/saved-properties">Saved properties</Link>
                </p>
              </>
            ) : (
              <p>
                <Link
                  href={`/login?returnTo=${encodeURIComponent(`/properties/${p.slug}?listing=${p.id}`)}`}
                >
                  Sign in to save this property
                </Link>
              </p>
            )}
            <p>
              <Link href={`/properties/compare?ids=${p.property_id}`}>
                Compare this property
              </Link>
            </p>
            {feedback && <p role="status">{feedback}</p>}
          </section>
          <section>
            <h2>Report inaccurate information</h2>
            {signedIn ? (
              <RequestForm
                path={`/properties/listings/${p.id}/report`}
                fields={[
                  {
                    name: "category",
                    label: "What needs checking?",
                    options: [
                      "price",
                      "location",
                      "availability",
                      "details",
                      "duplicate",
                      "other",
                    ].map((value) => ({ value, label: value })),
                  },
                  { name: "statement", label: "Details (10–1000 characters)" },
                ]}
                submitLabel="Send report"
              />
            ) : (
              <p>
                <Link
                  href={`/login?returnTo=${encodeURIComponent(`/properties/${p.slug}?listing=${p.id}`)}`}
                >
                  Sign in to report this listing
                </Link>
                . A verified email is required.
              </p>
            )}
          </section>
        </aside>
      </div>
    </section>
  );
}
function PriceHistory({ id }: { id: string }) {
  const [cursor, setCursor] = useState("");
  const data = useApiData<ApiSuccess<{
    history: { public_id: string; amount_minor: number | null; recorded_at: string; source: string; source_reference: string }[];
    pagination: { next_cursor: string | null };
    summary: { original_observed_asking_price_minor: number | null; latest_observed_asking_price_minor: number | null; price_change_minor: number | null; price_change_bps: number | null; first_seen_at: string | null; last_seen_at: string | null; days_observed: number; price_type: string };
  }>>(`/intelligence/listings/${id}/history?per_page=50${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`);
  return (
    <>
      {data.error && <p role="alert">{data.error}</p>}
      {data.data && <dl className="detail-facts">
        <div><dt>First seen</dt><dd>{checked(data.data.data.summary.first_seen_at)}</dd></div>
        <div><dt>Last seen</dt><dd>{checked(data.data.data.summary.last_seen_at)}</dd></div>
        <div><dt>Days observed</dt><dd>{data.data.data.summary.days_observed}</dd></div>
        <div><dt>Original asking price</dt><dd>{moneyLabel(data.data.data.summary.original_observed_asking_price_minor)}</dd></div>
        <div><dt>Latest asking price</dt><dd>{moneyLabel(data.data.data.summary.latest_observed_asking_price_minor)}</dd></div>
        <div><dt>Change</dt><dd>{data.data.data.summary.price_change_minor === null ? "Unknown" : `${data.data.data.summary.price_change_minor < 0 ? "−" : "+"}${moneyLabel(Math.abs(data.data.data.summary.price_change_minor))}`}{data.data.data.summary.price_change_bps === null ? "" : ` · ${(data.data.data.summary.price_change_bps / 100).toFixed(2)}%`}</dd></div>
      </dl>}
      <p>{data.data?.data.summary.price_type}</p>
      <ul>
        {data.data?.data.history.map((row) => (
          <li key={row.public_id}>
            {checked(row.recorded_at)} · {moneyLabel(row.amount_minor)} · {row.source} · <a href={row.source_reference} target="_blank" rel="noreferrer">Source</a>
          </li>
        ))}
      </ul>
      {cursor && <Button onClick={() => setCursor("")}>Latest prices</Button>}
      {data.data?.data.pagination.next_cursor && (
        <Button onClick={() => setCursor(data.data!.data.pagination.next_cursor!)}>
          Older prices
        </Button>
      )}
    </>
  );
}
function Offers({ slug, current }: { slug: string; current: string }) {
  const [cursor, setCursor] = useState("");
  const data = useApiData<CursorPage<PropertyListing>>(
    `/properties/${slug}/offers${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""}`,
  );
  const rows = data.data?.data.filter((row) => row.id !== current);
  return (
    <>
      {data.error && <p role="alert">{data.error}</p>}
      {data.ready && rows?.length === 0 && <p>No other offers on this page.</p>}
      <ul>
        {rows?.map((row) => (
          <li key={row.id}>
            <Link href={`/properties/${slug}?listing=${row.id}`}>
              {row.title}
            </Link>{" "}
            · {moneyLabel(row.asking_price_minor)} · {row.source}
          </li>
        ))}
      </ul>
      {cursor && <Button onClick={() => setCursor("")}>First offers</Button>}
      {data.data?.pagination.next_cursor && (
        <Button onClick={() => setCursor(data.data!.pagination.next_cursor!)}>
          More offers
        </Button>
      )}
    </>
  );
}
