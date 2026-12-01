"use client";
import { useEffect, useState } from "react";
import dynamic from "next/dynamic";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useApiData } from "@propertyradar/api-client/react";
import {
  moneyLabel,
  pesoToMinor,
  minorToPeso,
} from "@propertyradar/validation";
import type {
  CatalogOption,
  CursorPage,
  PropertyListing,
} from "@propertyradar/shared-types";
import { Button, Input, Select } from "../../components/atoms";
import { PropertyCard } from "../../components/organisms/property-card";
import { LocationPicker } from "./location-picker";
import { Dialog } from "../../components/molecules/dialog";
import { useMobileFilters } from "../../hooks/use-mobile-filters";
const PropertyMap = dynamic(() => import("./property-map"), {
  ssr: false,
  loading: () => <p role="status">Loading map…</p>,
});
const categories = [
  ["/properties", "All properties"],
  ["/properties/for-sale", "For sale"],
  ["/properties/for-rent", "For rent"],
  ["/properties/foreclosed", "Foreclosed"],
  ["/properties/auctions", "Auctions"],
  ["/properties/land", "Land"],
  ["/properties/commercial", "Commercial"],
] as const;
export function Discovery({
  title,
  defaults = {},
}: {
  title: string;
  defaults?: Record<string, string>;
}) {
  const params = useSearchParams();
  const path = usePathname();
  const router = useRouter();
  const initial = Object.fromEntries(params.entries());
  const [values, setValues] = useState<Record<string, string>>({
    ...defaults,
    ...initial,
  });
  const [query, setQuery] = useState(
    new URLSearchParams({ ...defaults, ...initial }).toString(),
  );
  const [cursor, setCursor] = useState("");
  const [error, setError] = useState("");
  const [view, setView] = useState<"list" | "map">("list");
  const [comparison, setComparison] = useState<string[]>([]);
  const [sourceSearch, setSourceSearch] = useState("");
  const [sourceTerm, setSourceTerm] = useState("");
  const mobileFilters = useMobileFilters();
  useEffect(() => {
    const timer = setTimeout(() => setSourceTerm(sourceSearch), 350);
    return () => clearTimeout(timer);
  }, [sourceSearch]);
  const types = useApiData<CursorPage<CatalogOption>>("/catalog/lookups/types");
  const sources = useApiData<CursorPage<CatalogOption>>(
    `/catalog/lookups/sources?q=${encodeURIComponent(sourceTerm)}`,
  );
  const source = useApiData<CursorPage<CatalogOption>>(
    values.source ? `/catalog/lookups/sources?id=${values.source}` : null,
  );
  const sourceOptions = [
    ...(source.data?.data ?? []),
    ...(sources.data?.data ?? []),
  ].filter((item, i, all) => all.findIndex((v) => v.id === item.id) === i);
  const data = useApiData<CursorPage<PropertyListing>>(
    `/properties?${query}${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`,
  );
  useEffect(() => {
    const timer = setTimeout(() => {
      const next = new URLSearchParams();
      Object.entries(values).forEach(([key, value]) => {
        if (value.trim() && key !== "cursor") next.set(key, value);
      });
      next.set("per_page", "24");
      setQuery(next.toString());
      setCursor("");
      router.replace(`${path}?${next.toString()}`, { scroll: false });
    }, 350);
    return () => clearTimeout(timer);
  }, [values, path, router]);
  function set(name: string, value: string) {
    setValues((old) => ({ ...old, [name]: value }));
  }
  function money(name: string, value: string) {
    try {
      const minor = pesoToMinor(value);
      setError("");
      set(name, minor === null ? "" : String(minor));
    } catch (error) {
      setError(error instanceof Error ? error.message : "Invalid amount");
    }
  }
  const textFilters = [
    ["min_lot", "Minimum lot area (m²)"],
    ["max_lot", "Maximum lot area (m²)"],
    ["min_floor", "Minimum floor area (m²)"],
    ["max_floor", "Maximum floor area (m²)"],
    ["bedrooms", "Bedrooms"],
  ] as const;
  const filterForm = (
    <form
            onSubmit={(e) => e.preventDefault()}
            className="property-filters"
          >
            <label htmlFor="property-query">Search listings</label>
            <Input
              id="property-query"
              value={values.q ?? ""}
              onChange={(e) => set("q", e.target.value)}
              maxLength={120}
              placeholder="Property or listing name"
            />
            <label htmlFor="transaction">Transaction</label>
            <Select
              id="transaction"
              value={values.transaction ?? ""}
              onChange={(e) => set("transaction", e.target.value)}
            >
              <option value="">All transactions</option>
              <option value="sale">Sale</option>
              <option value="rent">Rent</option>
              <option value="auction">Auction</option>
            </Select>
            <label htmlFor="property-type">Property type</label>
            <Select
              id="property-type"
              value={values.type ?? ""}
              onChange={(e) => set("type", e.target.value)}
            >
              <option value="">All types</option>
              {types.data?.data.map((type) => (
                <option value={type.id} key={type.id}>
                  {type.name}
                </option>
              ))}
            </Select>
            <LocationPicker
              value={values.location ?? ""}
              onChange={(value) => set("location", value)}
            />
            <div className="filter-pair">
              <div>
                <label htmlFor="min-price">Minimum price (₱)</label>
                <Input
                  id="min-price"
                  type="text"
                  inputMode="decimal"
                  key={`min-${path}`}
                  defaultValue={minorToPeso(initial.min_price)}
                  onChange={(e) => money("min_price", e.target.value)}
                />
              </div>
              <div>
                <label htmlFor="max-price">Maximum price (₱)</label>
                <Input
                  id="max-price"
                  type="text"
                  inputMode="decimal"
                  key={`max-${path}`}
                  defaultValue={minorToPeso(initial.max_price)}
                  onChange={(e) => money("max_price", e.target.value)}
                />
              </div>
            </div>
            <details>
              <summary>Area, bedrooms and source</summary>
              {textFilters.map(([name, label]) => (
                <div key={name}>
                  <label htmlFor={name}>{label}</label>
                  <Input
                    id={name}
                    type="number"
                    min={0}
                    step={name === "bedrooms" ? 1 : "0.01"}
                    value={values[name] ?? ""}
                    onChange={(e) => set(name, e.target.value)}
                  />
                </div>
              ))}
              <label htmlFor="source-search">Find a source</label>
              <Input
                id="source-search"
                value={sourceSearch}
                onChange={(e) => setSourceSearch(e.target.value)}
              />
              <label htmlFor="listing-source">Listing source</label>
              <Select
                id="listing-source"
                value={values.source ?? ""}
                onChange={(e) => set("source", e.target.value)}
              >
                <option value="">All sources</option>
                {sourceOptions.map((source) => (
                  <option value={source.id} key={source.id}>
                    {source.name}
                  </option>
                ))}
              </Select>
              <label htmlFor="auction-from">Auction deadline from</label>
              <Input
                id="auction-from"
                type="date"
                value={values.auction_from ?? ""}
                onChange={(e) => set("auction_from", e.target.value)}
              />
              <label htmlFor="auction-to">Auction deadline to</label>
              <Input
                id="auction-to"
                type="date"
                value={values.auction_to ?? ""}
                onChange={(e) => set("auction_to", e.target.value)}
              />
            </details>
            <Button
              type="button"
              onClick={() => {
                setValues({ ...defaults });
                setError("");
                router.replace(path);
              }}
            >
              Clear filters
            </Button>
          </form>
  );
  return (
    <section className="discovery-page">
      <div className="discovery-heading">
        <div>
          <p className="eyebrow">IESTRA PROPERTIES</p>
          <h1>{title}</h1>
          <p>
            Compare current offers and check the original source before making a
            decision.
          </p>
          {values.market === "cebu" && <p>Cebu market · <button type="button" onClick={() => set("market", "")}>Show all locations</button></p>}
        </div>
        <Link
          href={`/properties/compare${comparison.length ? `?ids=${comparison.join(",")}` : ""}`}
        >
          Compare properties ({comparison.length}/4)
        </Link>
      </div>
      <nav aria-label="Property categories" className="property-categories">
        {categories.map(([href, label]) => (
          <Link
            key={href}
            href={href}
            aria-current={path === href ? "page" : undefined}
          >
            {label}
          </Link>
        ))}
      </nav>
      <div className="discovery-layout">
        <aside aria-label="Property filters">
          {mobileFilters ? <Dialog title="Property filters" description="Adjust filters to update the listings." trigger={<Button type="button">Filters</Button>}>{filterForm}</Dialog> : filterForm}
        </aside>
        <div>
          <div className="results-toolbar">
            <p aria-live="polite">
              {!data.ready
                ? "Loading offers…"
                : data.error
                  ? "Offers unavailable"
                  : `${data.data?.data.length ?? 0} offers on this page`}
            </p>
            <div>
              <label htmlFor="property-sort" className="sr-only">
                Sort offers
              </label>
              <Select
                id="property-sort"
                value={values.sort ?? "newest"}
                onChange={(e) => set("sort", e.target.value)}
              >
                <option value="newest">Recently published</option>
                <option value="price_low">Price: low to high</option>
                <option value="price_high">Price: high to low</option>
              </Select>
            </div>
            <div className="view-toggle">
              <Button
                aria-pressed={view === "list"}
                onClick={() => setView("list")}
              >
                List
              </Button>
              <Button
                aria-pressed={view === "map"}
                onClick={() => setView("map")}
              >
                Map
              </Button>
            </div>
          </div>
          {(error || data.error) && <p role="alert">{error || data.error}</p>}
          {view === "map" ? (
            <PropertyMap filters={query} />
          ) : (
            <>
              <div className="property-results">
                {data.data?.data.map((listing) => (
                  <PropertyCard
                    key={listing.id}
                    property={{
                      href: `/properties/${listing.slug}?listing=${listing.id}`,
                      title: listing.title,
                      location: [listing.barangay, listing.city]
                        .filter(Boolean)
                        .join(", "),
                      priceLabel:
                        moneyLabel(listing.asking_price_minor) +
                        (listing.transaction_type === "rent"
                          ? (listing.rental_period ? ` / ${listing.rental_period}` : " / period unknown")
                          : ""),
                      facts: [
                        listing.property_type,
                        listing.lot_area
                          ? `${listing.lot_area} m² lot`
                          : "Lot area unknown",
                        listing.floor_area
                          ? `${listing.floor_area} m² floor`
                          : "Floor area unknown",
                        listing.bedrooms != null
                          ? `${listing.bedrooms} bedrooms`
                          : null,
                      ]
                        .filter(Boolean)
                        .join(" · "),
                      source: listing.source,
                      status: listing.status,
                      checked: listing.last_checked_at
                        ? new Intl.DateTimeFormat("en-PH", {
                            dateStyle: "medium",
                            timeZone: "Asia/Manila",
                          }).format(new Date(listing.last_checked_at))
                        : "unknown",
                      image: listing.thumbnail_url
                        ? { src: listing.thumbnail_url, alt: listing.thumbnail_alt ?? listing.title }
                        : undefined,
                      children: (
                        <label>
                          <input
                            type="checkbox"
                            checked={comparison.includes(listing.property_id)}
                            disabled={
                              comparison.length >= 4 &&
                              !comparison.includes(listing.property_id)
                            }
                            onChange={(e) =>
                              setComparison((old) =>
                                e.target.checked
                                  ? [...old, listing.property_id]
                                  : old.filter(
                                      (id) => id !== listing.property_id,
                                    ),
                              )
                            }
                          />{" "}
                          Compare property
                        </label>
                      ),
                    }}
                  />
                ))}
              </div>
              {data.ready && !data.error && data.data?.data.length === 0 && (
                <div className="coverage-state">
                  <h2>No matching published listings</h2>
                  <p>
                    Try a wider area or fewer filters. Unverified listings and
                    unknown private locations are not displayed.
                  </p>
                </div>
              )}
              <nav aria-label="Listing pages" className="account-links">
                {cursor && (
                  <Button onClick={() => setCursor("")}>First page</Button>
                )}
                {data.data?.pagination.next_cursor && (
                  <Button
                    onClick={() =>
                      setCursor(data.data!.pagination.next_cursor!)
                    }
                  >
                    Next 24 offers
                  </Button>
                )}
              </nav>
            </>
          )}
        </div>
      </div>
    </section>
  );
}
