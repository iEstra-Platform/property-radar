"use client";

import Link from "next/link";
import Image from "next/image";
import { useEffect, useRef, useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import { api } from "@propertyradar/api-client";
import type { CatalogOption, CursorPage } from "@propertyradar/shared-types";
import { HomeSearch } from "../../features/search/home-search";
import { LocationPicker } from "../../features/property-radar/location-picker";
import { PropertyCard } from "../organisms/property-card";
import { moneyLabel } from "@propertyradar/validation";
import type { PublicDevelopment, PublicListing, PublicPage } from "../../services/public-data";
import { DevelopmentCard } from "../../features/condo-radar/development-card";

const cityPreferenceKey = "iestra.home.city";

export function HomeTemplate({ listings: initialListings, developments: initialDevelopments }: { listings: PublicPage<PublicListing>; developments: PublicPage<PublicDevelopment> }) {
  const [cityId, setCityId] = useState("");
  const [restored, setRestored] = useState(false);
  const [choosing, setChoosing] = useState(false);
  const userChangedLocation = useRef(false);
  const locationRequest = useRef(0);
  const locationAbort = useRef<AbortController | null>(null);
  const [locationMessage, setLocationMessage] = useState("");
  const [outsideCoverage, setOutsideCoverage] = useState(false);
  function detectLocation(automatic = false) {
    if (!navigator.geolocation) { if (!automatic) setLocationMessage("Location is unavailable in this browser. Choose a city to browse."); return; }
    if (automatic && userChangedLocation.current) return;
    locationAbort.current?.abort();
    const request = ++locationRequest.current;
    setLocationMessage("Finding your city…");
    navigator.geolocation.getCurrentPosition(async position => {
      if (request !== locationRequest.current || (automatic && userChangedLocation.current)) return;
      try {
        const controller = new AbortController();
        locationAbort.current = controller;
        const result = await api<{data: {city: {id: string; name: string} | null}}>("/catalog/resolve-home-city", {signal: controller.signal, method: "POST", body: JSON.stringify({latitude: position.coords.latitude, longitude: position.coords.longitude, accuracy: position.coords.accuracy})});
        if (request !== locationRequest.current || (automatic && userChangedLocation.current)) return;
        if (result?.data.city) { setCityId(result.data.city.id); setOutsideCoverage(false); setLocationMessage(`Location found: ${result.data.city.name}.`); if (!automatic) { try { localStorage.setItem(cityPreferenceKey, result.data.city.id); } catch { /* Preference is optional. */ } } }
        else { setCityId(""); setOutsideCoverage(true); if (!automatic) { try { localStorage.removeItem(cityPreferenceKey); } catch { /* Preference is optional. */ } } setLocationMessage("Your city could not be determined from this location. Choose a city to browse."); }
      } catch { if (request === locationRequest.current) setLocationMessage("Location is temporarily unavailable. Choose a city to browse."); }
    }, () => { if (request === locationRequest.current) setLocationMessage("Location permission was denied or timed out. Choose a city to browse."); }, {enableHighAccuracy: false, timeout: 10000, maximumAge: 60000});
  }
  useEffect(() => {
    let active = true;
    const requestCounter = locationRequest;
    const controllerRef = locationAbort;
    if (navigator.permissions && navigator.geolocation) void navigator.permissions.query({name: "geolocation"}).then(permission => {
      let saved = false;
      try { saved = /^[0-9a-hjkmnp-tv-z]{26}$/i.test(localStorage.getItem(cityPreferenceKey) ?? ""); } catch { /* Storage is optional. */ }
      if (active && permission.state === "granted" && !saved && !userChangedLocation.current) detectLocation(true);
    }).catch(() => {});
    return () => { active = false; requestCounter.current++; controllerRef.current?.abort(); };
  }, []);
  useEffect(() => {
    let active = true;
    queueMicrotask(() => {
      if (!active) return;
      try {
        const saved = localStorage.getItem(cityPreferenceKey);
        if (!userChangedLocation.current && saved && /^[0-9a-hjkmnp-tv-z]{26}$/i.test(saved)) setCityId(saved);
      } catch { /* Browsing works without device storage. */ }
      setRestored(true);
    });
    return () => { active = false; };
  }, []);
  const city = useApiData<CursorPage<CatalogOption>>(cityId ? `/catalog/lookups/locations?id=${encodeURIComponent(cityId)}&level=city` : null);
  const selected = city.data?.data.find(item => item.id === cityId && item.level === "city");
  const propertyFeed = useApiData<PublicPage<PublicListing>>(selected ? `/properties?location=${encodeURIComponent(selected.id)}&sort=newest&per_page=6` : null);
  const condoFeed = useApiData<PublicPage<PublicDevelopment>>(selected ? `/condos?city=${encodeURIComponent(selected.id)}&sort=newest&per_page=6` : null);
  const listings = selected ? { data: propertyFeed.data?.data ?? [], unavailable: !!propertyFeed.error } : initialListings;
  const developments = selected ? { data: condoFeed.data?.data ?? [], unavailable: !!condoFeed.error } : initialDevelopments;
  const resolving = !restored || (!!cityId && !city.ready);
  const invalidCity = !!cityId && city.ready && !selected;
  function changeCity(id: string) {
    userChangedLocation.current = true;
    locationRequest.current++;
    locationAbort.current?.abort();
    setOutsideCoverage(false);
    setLocationMessage("");
    setCityId(id);
    try { if (id) localStorage.setItem(cityPreferenceKey, id); else localStorage.removeItem(cityPreferenceKey); } catch { /* Preference is optional. */ }
  }
  return <>
    <section className="hero home-hero">
      <Image src="/images/hero/iestra-home-hero.webp" alt="" fill priority sizes="100vw" className="home-hero-image" />
      <div className="home-hero-copy"><p className="home-coverage">Real estate, in perspective.</p><h1>Find property. See the bigger picture.</h1><p className="lead">Explore properties and new developments.</p></div>
      <HomeSearch key={selected?.id ?? "all"} selectedCity={selected?.id ?? ""} />
    </section>
    <section className="home-locations" aria-labelledby="home-location-heading"><h2 id="home-location-heading">Location</h2><p>{selected ? `Showing inventory in ${selected.name}.` : "Browse all available locations or choose a city."}</p><button type="button" onClick={() => setChoosing(!choosing)} aria-expanded={choosing}>{selected ? "Change location" : "Choose location"}</button>{cityId && <button type="button" onClick={() => changeCity("")}>Clear location</button>}<button type="button" onClick={() => { userChangedLocation.current = true; detectLocation(); }}>Use my location</button>{locationMessage && <p role="status">{locationMessage}</p>}<p>City detection uses simplified 2020 boundaries from <a href="https://www.geoboundaries.org/">geoBoundaries</a>, based on NAMRIA, PSA and OCHA data, under <a href="https://creativecommons.org/licenses/by/3.0/igo/">CC BY 3.0 IGO</a>.</p>{choosing && <><LocationPicker value={cityId} onChange={changeCity} cityOnly clearOnQueryChange={false}/></>}{invalidCity && <p role="alert">{city.error ? "The selected location could not be loaded. Try again or choose another city." : "The saved city is unavailable. Choose another location."}</p>}</section>
    <section className="home-data-section" aria-labelledby="home-properties-heading"><div className="section-heading"><h2 id="home-properties-heading">{selected ? `Properties in ${selected.name}` : "Browse properties"}</h2><Link href={selected ? `/properties?location=${encodeURIComponent(selected.id)}` : "/properties"}>Browse properties</Link></div>
      {resolving || (selected && !propertyFeed.ready) ? <p role="status">Loading properties…</p> : (invalidCity || outsideCoverage) ? <p>Select a location to see its properties.</p> : listings.unavailable ? <p role="status">Properties are temporarily unavailable. Please try again later.</p> : listings.data.length === 0 ? <p>No published properties are currently available{selected ? ` in ${selected.name}` : ""}. Choose another location to continue browsing.</p> : <div className="property-results">{listings.data.slice(0,6).map(item => <PropertyCard key={item.id} property={{href:`/properties/${item.slug}?listing=${encodeURIComponent(item.id)}`,title:item.title,location:[item.barangay,item.city].filter(Boolean).join(", ") || "Location not specified",priceLabel:moneyLabel(item.asking_price_minor)+(item.transaction_type === "rent" && item.asking_price_minor != null ? (item.rental_period ? ` / ${item.rental_period}` : " / period unknown") : ""),facts:[item.property_type,item.lot_area != null ? `${item.lot_area} m² lot` : null,item.floor_area != null ? `${item.floor_area} m² floor` : null,item.bedrooms != null ? `${item.bedrooms} bedrooms` : null].filter(Boolean).join(" · "),source:item.source,checked:item.last_checked_at ? new Intl.DateTimeFormat("en-PH",{dateStyle:"medium",timeZone:"Asia/Manila"}).format(new Date(item.last_checked_at)) : "unknown",status:item.transaction_type,image:item.thumbnail_url ? {src:item.thumbnail_url,alt:item.thumbnail_alt ?? item.title} : undefined}} />)}</div>}
    </section>
    <section className="home-data-section" aria-labelledby="home-condos-heading"><div className="section-heading"><h2 id="home-condos-heading">{selected ? `Condo developments in ${selected.name}` : "Browse condo developments"}</h2><Link href={selected ? `/condos?city=${encodeURIComponent(selected.id)}` : "/condos"}>Browse condo developments</Link></div>
      {resolving || (selected && !condoFeed.ready) ? <p role="status">Loading condo developments…</p> : (invalidCity || outsideCoverage) ? <p>Select a location to see its condo developments.</p> : developments.unavailable ? <p role="status">Condo developments are temporarily unavailable. Please try again later.</p> : developments.data.length === 0 ? <p>No published condo developments are currently available{selected ? ` in ${selected.name}` : ""}. Choose another location to continue browsing.</p> : <div className="condo-grid home-condo-grid">{developments.data.slice(0,6).map(item => <DevelopmentCard key={item.id} item={item}/>)}</div>}
    </section>
    <section className="entry-section" aria-labelledby="explore-heading"><div className="section-heading"><h2 id="explore-heading">Explore real estate</h2><p>Start with the information that matters to you.</p></div><div className="entry-grid"><article><h3>Properties</h3><p>Browse homes, land, commercial spaces and foreclosure listings.</p><Link href="/properties">Browse properties →</Link></article><article><h3>Condominiums</h3><p>Explore new developments, construction updates and turnover information.</p><Link href="/condos">Explore developments →</Link></article><article><h3>Market insights</h3><p>View available market activity and understand how asking prices are presented.</p><Link href="/intelligence/market">View insights →</Link></article><article><h3>Calculators</h3><p>Consider financing, acquisition costs and potential rental income.</p><Link href="/intelligence/calculators">Explore calculators →</Link></article></div></section>
    <section className="editorial-note"><h2>Context for your next decision.</h2><p>Source details and verification dates help you understand what is known. When information is unavailable, we make that clear.</p></section>
  </>;
}
