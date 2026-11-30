"use client";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useApiData } from "@propertyradar/api-client/react";
import type { ApiSuccess, PropertyListing } from "@propertyradar/shared-types";
import { moneyLabel } from "@propertyradar/validation";
export function PropertyComparison() {
  const params = useSearchParams();
  const ids = (params.get("ids") ?? "").split(",").filter(Boolean).slice(0, 4);
  const query = new URLSearchParams();
  ids.forEach((id) => query.append("ids[]", id));
  const data = useApiData<ApiSuccess<PropertyListing[]>>(
    ids.length ? `/properties/comparison?${query}` : null,
  );
  return (
    <section className="property-detail">
      <h1>Compare properties</h1>
      <p>
        Compare up to four physical properties using one current offer each.
        Confirm the terms and original source; asking prices are not appraisals.
      </p>
      <Link href="/properties">Browse properties to add a comparison</Link>
      {data.error && <p role="alert">{data.error}</p>}
      {!ids.length && (
        <p>Select Compare property on a property card to begin.</p>
      )}
      {data.data?.data.length === 0 && (
        <p>No selected properties currently have a published offer.</p>
      )}
      {!!data.data?.data.length && (
        <div className="comparison-scroll">
          <table className="comparison-table">
            <thead>
              <tr>
                <th>Property</th>
                {data.data.data.map((row) => (
                  <th key={row.property_id}>
                    <Link href={`/properties/${row.slug}?listing=${row.id}`}>
                      {row.title}
                    </Link>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {(
                [
                  [
                    "Asking price",
                    (row: PropertyListing) =>
                      moneyLabel(row.asking_price_minor),
                  ],
                  [
                    "Location",
                    (row: PropertyListing) =>
                      [row.barangay, row.city].filter(Boolean).join(", "),
                  ],
                  [
                    "Property type",
                    (row: PropertyListing) => row.property_type,
                  ],
                  [
                    "Lot area",
                    (row: PropertyListing) =>
                      row.lot_area ? `${row.lot_area} m²` : "Unknown",
                  ],
                  [
                    "Floor area",
                    (row: PropertyListing) =>
                      row.floor_area ? `${row.floor_area} m²` : "Unknown",
                  ],
                  [
                    "Bedrooms",
                    (row: PropertyListing) => row.bedrooms ?? "Unknown",
                  ],
                  ["Source", (row: PropertyListing) => row.source],
                ] as const
              ).map(([label, value]) => (
                <tr key={label}>
                  <th>{label}</th>
                  {data.data!.data.map((row) => (
                    <td key={row.property_id}>{value(row)}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
