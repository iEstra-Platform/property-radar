import Link from "next/link";
import Image from "next/image";
import { HomeSearch } from "../../features/search/home-search";
import { PropertyCard } from "../organisms/property-card";
import { moneyLabel } from "@propertyradar/validation";
import type { PublicDevelopment, PublicListing, PublicPage } from "../../services/public-data";
import { DevelopmentCard } from "../../features/condo-radar/development-card";

export function HomeTemplate({ listings, developments, locations = [] }: { listings: PublicPage<PublicListing>; developments: PublicPage<PublicDevelopment>; locations?: {id:string;name:string}[] }) {
  return <>
    <section className="hero home-hero">
      <Image src="/images/hero/iestra-home-hero.webp" alt="" fill priority sizes="100vw" className="home-hero-image" />
      <div className="home-hero-copy"><p className="home-coverage">Real estate, in perspective.</p><h1>Find property. See the bigger picture.</h1><p className="lead">Explore properties, new developments and investment opportunities across Cebu.</p></div>
      <HomeSearch />
    </section>
    {locations.length > 0 && <section className="home-locations" aria-labelledby="home-locations-heading"><h2 id="home-locations-heading">Explore Cebu by location</h2><div>{locations.map(location => <Link key={location.id} href={`/properties?location=${encodeURIComponent(location.id)}`}>{location.name}</Link>)}</div></section>}
    <section className="home-data-section" aria-labelledby="home-properties-heading"><div className="section-heading"><h2 id="home-properties-heading">Properties in Cebu</h2><Link href="/properties?market=cebu">Browse properties</Link></div>
      {listings.unavailable ? <p role="status">Properties are temporarily unavailable. Please try again later.</p> : listings.data.length === 0 ? <p>No published properties are currently available in Cebu.</p> : <div className="property-results">{listings.data.slice(0,6).map(item => <PropertyCard key={item.id} property={{href:`/properties/${item.slug}?listing=${encodeURIComponent(item.id)}`,title:item.title,location:[item.barangay,item.city].filter(Boolean).join(", ") || "Location not specified",priceLabel:moneyLabel(item.asking_price_minor)+(item.transaction_type === "rent" && item.asking_price_minor != null ? " / listed rental period" : ""),facts:[item.property_type,item.lot_area != null ? `${item.lot_area} m² lot` : null,item.floor_area != null ? `${item.floor_area} m² floor` : null,item.bedrooms != null ? `${item.bedrooms} bedrooms` : null].filter(Boolean).join(" · "),source:item.source,checked:item.last_checked_at ? new Intl.DateTimeFormat("en-PH",{dateStyle:"medium",timeZone:"Asia/Manila"}).format(new Date(item.last_checked_at)) : "unknown",status:item.transaction_type,image:item.thumbnail_url ? {src:item.thumbnail_url,alt:""} : undefined}} />)}</div>}
    </section>
    <section className="home-data-section" aria-labelledby="home-condos-heading"><div className="section-heading"><h2 id="home-condos-heading">Condo developments in Cebu</h2><Link href="/condos?market=cebu">Browse condo developments</Link></div>
      {developments.unavailable ? <p role="status">Condo developments are temporarily unavailable. Please try again later.</p> : developments.data.length === 0 ? <p>No published condo developments are currently available in Cebu.</p> : <div className="condo-grid home-condo-grid">{developments.data.slice(0,6).map(item => <DevelopmentCard key={item.id} item={item}/>)}</div>}
    </section>
    <section className="entry-section" aria-labelledby="explore-heading"><div className="section-heading"><h2 id="explore-heading">Explore real estate in Cebu</h2><p>Start with the information that matters to you.</p></div><div className="entry-grid"><article><h3>Properties</h3><p>Browse homes, land, commercial spaces and foreclosure listings.</p><Link href="/properties">Browse properties →</Link></article><article><h3>Condominiums</h3><p>Explore new developments, construction updates and turnover information.</p><Link href="/condos">Explore developments →</Link></article><article><h3>Market insights</h3><p>View available market activity and understand how asking prices are presented.</p><Link href="/intelligence/market">View insights →</Link></article><article><h3>Calculators</h3><p>Consider financing, acquisition costs and potential rental income.</p><Link href="/intelligence/calculators">Explore calculators →</Link></article></div></section>
    <section className="editorial-note"><h2>Context for your next decision.</h2><p>Source details and verification dates help you understand what is known. When information is unavailable, we make that clear.</p></section>
  </>;
}
