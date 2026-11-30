"use client";
import Link from "next/link";
import { useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import type { CursorPage } from "@propertyradar/shared-types";
import { Button } from "../../components/atoms";
export function SavedProperties() {
  const [cursor, setCursor] = useState("");
  const [feedback, setFeedback] = useState("");
  const data = useApiData<
    CursorPage<{
      id: string;
      property_id: string;
      slug: string | null;
      title: string | null;
    }>
  >(
    `/properties/saved${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""}`,
  );
  return (
    <section>
      <h1>Saved properties</h1>
      {data.error && <p role="alert">{data.error}</p>}
      {feedback && <p role="status">{feedback}</p>}
      {data.data?.data.length === 0 && (
        <p>
          No saved properties yet.{" "}
          <Link href="/properties">Browse properties</Link>.
        </p>
      )}
      <ul className="organization-list">
        {data.data?.data.map((property) => (
          <li key={property.id}>
            {property.title && property.slug ? (
              <Link href={`/properties/${property.slug}`}>
                {property.title}
              </Link>
            ) : (
              <p>Saved property currently unavailable</p>
            )}
            <Button
              onClick={async () => {
                try {
                  await api(`/properties/${property.property_id}/save`, {
                    method: "DELETE",
                  });
                  setFeedback("Property removed.");
                  data.reload();
                } catch (error) {
                  setFeedback(errorMessage(error));
                }
              }}
            >
              Remove saved property
            </Button>
          </li>
        ))}
      </ul>
      {cursor && <Button onClick={() => setCursor("")}>First page</Button>}
      {data.data?.pagination.next_cursor && (
        <Button onClick={() => setCursor(data.data!.pagination.next_cursor!)}>
          More saved properties
        </Button>
      )}
    </section>
  );
}
