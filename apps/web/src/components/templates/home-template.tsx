import Link from "next/link";
import { DiscoveryForm } from "../../features/search/discovery-form";
import { PropertyCard } from "../organisms/property-card";
import type { PublicDevelopment, PublicListing } from "../../services/public-data";

function peso(minor: number | null): string {
  return minor === null ? "Price not disclosed" : new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", maximumFractionDigits: 0 }).format(minor / 100);
}

export function HomeTemplate({ listings, foreclosures, developments }: { listings: PublicListing[]; foreclosures: PublicListing[]; developments: PublicDevelopment[] }) {
  return (
    <>
      <section className="hero">
        <p className="eyebrow">CEBU, PHILIPPINES</p>
        <h1>
          A clearer view of
          <br />
          the property market.
        </h1>
        <p className="lead">
          Explore properties and follow condominium developments in one place.
        </p>
        <DiscoveryForm />
        <p className="availability">Published property records show their source and last checked date. Development information is shown when verified sources are available.</p>
      </section>
      {listings.length > 0 && <section className="home-data-section" aria-labelledby="recent-listings-heading">
        <div className="section-heading"><p className="eyebrow">PROPERTYRADAR</p><h2 id="recent-listings-heading">Recently checked listings</h2><Link href="/properties">Browse properties</Link></div>
        <div className="property-results">{listings.slice(0, 6).map((item) => <PropertyCard key={item.id} property={{ href: `/properties/${item.slug}`, title: item.title, location: [item.barangay, item.city].filter(Boolean).join(", ") || "Location not specified", priceLabel: peso(item.asking_price_minor), facts: item.property_type, source: item.source, checked: item.last_checked_at ? new Intl.DateTimeFormat("en-PH", { dateStyle: "medium" }).format(new Date(item.last_checked_at)) : "unknown", status: item.transaction_type, image: item.thumbnail_url ? { src: item.thumbnail_url, alt: "" } : undefined }} />)}</div>
      </section>}
      {foreclosures.length > 0 && <section className="home-data-section" aria-labelledby="foreclosure-heading">
        <div className="section-heading"><p className="eyebrow">PROPERTYRADAR</p><h2 id="foreclosure-heading">Foreclosure listings</h2><Link href="/properties/foreclosed">View foreclosures</Link></div>
        <div className="property-results">{foreclosures.slice(0, 4).map((item) => <PropertyCard key={item.id} property={{ href: `/properties/${item.slug}`, title: item.title, location: [item.barangay, item.city].filter(Boolean).join(", ") || "Location not specified", priceLabel: peso(item.asking_price_minor), facts: item.property_type, checked: item.last_checked_at ? new Intl.DateTimeFormat("en-PH", { dateStyle: "medium" }).format(new Date(item.last_checked_at)) : "unknown", status: item.transaction_type }} />)}</div>
      </section>}
      {developments.length > 0 && <section className="home-data-section" aria-labelledby="developments-heading">
        <div className="section-heading"><p className="eyebrow">CONDORADAR</p><h2 id="developments-heading">Verified development updates</h2><Link href="/condos">Browse developments</Link></div>
        <div className="home-development-list">{developments.slice(0, 6).map((item) => <article key={item.id}><p className="eyebrow">{item.developer}</p><h3><Link href={`/condos/${item.slug}`}>{item.name}</Link></h3><p>{item.city ?? "Location not specified"} · {item.status.replaceAll("_", " ")}</p><p>{peso(item.min_verified_price_minor)} · checked {item.last_verified_at ? new Intl.DateTimeFormat("en-PH", { dateStyle: "medium" }).format(new Date(item.last_verified_at)) : "unknown"}</p></article>)}</div>
      </section>}
      <section className="entry-section" aria-labelledby="explore-heading">
        <div className="section-heading">
          <p className="eyebrow">TWO WAYS TO EXPLORE</p>
          <h2 id="explore-heading">Find your starting point</h2>
        </div>
        <div className="entry-grid">
          <article>
            <span className="entry-number">01</span>
            <h3>PropertyRadar</h3>
            <p>
              Residential, commercial, land, and foreclosed properties. A
              focused view of available opportunities.
            </p>
            <Link href="/property-radar">
              Browse properties <span aria-hidden="true">→</span>
            </Link>
          </article>
          <article>
            <span className="entry-number">02</span>
            <h3>CondoRadar</h3>
            <p>
              New developments, pre-selling projects, construction progress, and
              ready-for-occupancy condominiums.
            </p>
            <Link href="/condo-radar">
              Explore developments <span aria-hidden="true">→</span>
            </Link>
          </article>
        </div>
      </section>
      <section className="editorial-note">
        <h2>Context before commitment.</h2>
        <p>Listings are checked against authorized sources. Where details are unknown or unverified, the product keeps that distinction visible. Coverage begins in Cebu.</p>
      </section>
    </>
  );
}
