"use client";
import { useState } from "react";
import { useApiData } from "@propertyradar/api-client/react";
import { api, errorMessage } from "@propertyradar/api-client";
import type { ApiSuccess } from "@propertyradar/shared-types";
import { Button, Checkbox, Input } from "../../components/atoms";
import { EmptyState } from "../../components/molecules/states";
interface CursorPage {
  data: {
    id: string;
    action?: string;
    occurred_at?: string;
    property_public_id?: string;
  }[];
  pagination: { next_cursor: string | null };
}
export function AccountCollection({
  resource,
}: {
  resource: "saved-properties" | "activity";
}) {
  const [cursor, setCursor] = useState("");
  const data = useApiData<CursorPage>(
    `/account/${resource}${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""}`,
  );
  return (
    <section>
      <h1>
        {resource === "activity" ? "Account activity" : "Saved properties"}
      </h1>
      {data.error && <p role="alert">{data.error}</p>}
      {data.data?.data.length === 0 && (
        <EmptyState
          title={
            resource === "activity"
              ? "No activity yet"
              : "No saved properties yet"
          }
        >
          {resource === "activity"
            ? "Your account activity will appear here."
            : "Properties you save will appear here as listings become available."}
        </EmptyState>
      )}
      <ul>
        {data.data?.data.map((row) => (
          <li key={row.id}>
            {row.action ?? row.property_public_id}
            {row.occurred_at &&
              ` · ${new Intl.DateTimeFormat("en-PH", { timeZone: "Asia/Manila", dateStyle: "medium", timeStyle: "short" }).format(new Date(row.occurred_at))}`}
          </li>
        ))}
      </ul>
      {cursor && <Button onClick={() => setCursor("")}>First page</Button>}
      {data.data?.pagination.next_cursor && (
        <Button onClick={() => setCursor(data.data!.pagination.next_cursor!)}>
          Next page
        </Button>
      )}
    </section>
  );
}
interface Preferences {
  categories: Record<string, boolean>;
  alert_interval_minutes: number;
}
export function NotificationPreferences() {
  const data = useApiData<ApiSuccess<Preferences>>("/account/preferences");
  return (
    <section>
      <h1>Notification preferences</h1>
      {data.error && <p role="alert">{data.error}</p>}
      {data.data && <PreferenceForm initial={data.data.data} />}
    </section>
  );
}
function PreferenceForm({ initial }: { initial: Preferences }) {
  const [categories, setCategories] = useState(initial.categories);
  const [interval, setInterval] = useState(
    String(initial.alert_interval_minutes),
  );
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  return (
    <form
      className="account-form"
      onSubmit={async (event) => {
        event.preventDefault();
        setPending(true);
        setError("");
        try {
          await api("/account/preferences", {
            method: "PUT",
            body: JSON.stringify({
              categories,
              alert_interval_minutes: Number(interval),
            }),
          });
          setMessage("Preferences saved.");
        } catch (error) {
          setError(errorMessage(error));
        } finally {
          setPending(false);
        }
      }}
    >
      <p>Security and account verification emails are always sent.</p>
      {Object.entries(categories).map(([key, value]) => (
        <label key={key}>
          <Checkbox
            checked={value}
            onChange={(event) =>
              setCategories({ ...categories, [key]: event.target.checked })
            }
          />{" "}
          {key.replaceAll("_", " ")}
        </label>
      ))}
      <label htmlFor="alert-interval">
        Minimum time between alerts (minutes)
      </label>
      <Input
        id="alert-interval"
        type="number"
        required
        min={1}
        value={interval}
        onChange={(event) => setInterval(event.target.value)}
      />
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      <Button disabled={pending}>Save preferences</Button>
    </form>
  );
}
