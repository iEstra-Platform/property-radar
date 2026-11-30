"use client";
import { navigateSession } from "@propertyradar/api-client";
import { useState } from "react";
import { Button } from "../../components/atoms";
import { useApiData, useSession } from "@propertyradar/api-client/react";
import type { ApiSuccess } from "@propertyradar/shared-types";
import { RequestForm } from "./request-form";
import { MfaManager } from "../authentication/mfa-manager";
import { Skeleton } from "../../components/atoms";
interface Profile {
  id: string;
  name: string;
  email: string;
  mfa_enabled: boolean;
}
export function AccountSettings() {
  const profile = useApiData<ApiSuccess<Profile>>("/account/profile");
  if (!profile.ready) return <Skeleton />;
  if (!profile.data) return <p role="alert">{profile.error}</p>;
  return (
    <section>
      <h1>Account settings</h1>
      <RequestForm
        title="Profile"
        path="/account/profile"
        method="PATCH"
        initial={{
          name: profile.data.data.name,
          email: profile.data.data.email,
        }}
        fields={[
          { name: "name", label: "Name" },
          { name: "email", label: "Email address", type: "email" },
          { name: "password", label: "Current password", type: "password" },
        ]}
        onSuccess={(data) => {
          if (data.signed_out) navigateSession("/login");
          else profile.reload();
        }}
      />
      <section className="account-section">
        <h2>Account deactivation</h2>
        <p>
          Deactivation signs you out and prevents new sign-ins. Contact support
          to request reactivation.
        </p>
        <RequestForm
          path="/account/deactivate"
          submitLabel="Deactivate account"
          fields={[
            { name: "password", label: "Current password", type: "password" },
            { name: "reason", label: "Reason" },
          ]}
          onSuccess={() => navigateSession("/login")}
        />
      </section>
      <section className="account-section">
        <h2>Request account deletion</h2>
        <p>
          Your request will be recorded for privacy review. Transfer ownership
          of active organizations before requesting deletion.
        </p>
        <RequestForm
          path="/account/deletion-request"
          submitLabel="Submit deletion request"
          fields={[
            { name: "password", label: "Current password", type: "password" },
            { name: "reason", label: "Reason for deletion" },
          ]}
        />
      </section>
    </section>
  );
}
interface Sessions {
  data: {
    id: string;
    device: string;
    current: boolean;
    last_active_at: string;
  }[];
  pagination: { next_cursor: string | null };
}
export function SecuritySettings() {
  const profile = useApiData<ApiSuccess<Profile>>("/account/profile");
  const state = useSession();
  const [cursor, setCursor] = useState("");
  const sessions = useApiData<Sessions>(
    `/account/sessions${cursor ? "?cursor=" + encodeURIComponent(cursor) : ""}`,
  );
  return (
    <section>
      <h1>Security settings</h1>
      <RequestForm
        title="Change password"
        path="/account/password"
        fields={[
          {
            name: "current_password",
            label: "Current password",
            type: "password",
          },
          { name: "password", label: "New password", type: "password" },
          {
            name: "password_confirmation",
            label: "Confirm new password",
            type: "password",
          },
        ]}
        submitLabel="Change password"
        onSuccess={() => navigateSession("/login")}
      />
      {profile.data && (
        <MfaManager
          enabled={profile.data.data.mfa_enabled}
          privileged={state.session?.user?.roles.some(
            (role) => role.privileged,
          )}
        />
      )}
      <section className="account-section">
        <h2>Active sessions</h2>
        {sessions.error && <p role="alert">{sessions.error}</p>}
        {sessions.data?.data.map((session) => (
          <div key={session.id} className="session-row">
            <p>
              {session.device || "Browser session"}{" "}
              {session.current && "(this session)"}
            </p>
            <RequestForm
              path={`/account/sessions/${session.id}`}
              method="DELETE"
              fields={[
                {
                  name: "password",
                  label: "Current password",
                  type: "password",
                },
              ]}
              submitLabel="Revoke session"
              onSuccess={() => {
                if (session.current) navigateSession("/login");
                else sessions.reload();
              }}
            />
          </div>
        ))}
        {cursor && (
          <Button onClick={() => setCursor("")}>First sessions</Button>
        )}
        {sessions.data?.pagination.next_cursor && (
          <Button
            onClick={() => setCursor(sessions.data!.pagination.next_cursor!)}
          >
            Next sessions
          </Button>
        )}
        <RequestForm
          title="Sign out every session"
          path="/account/sessions"
          method="DELETE"
          fields={[
            { name: "password", label: "Current password", type: "password" },
          ]}
          submitLabel="Revoke all sessions"
          onSuccess={() => navigateSession("/login")}
        />
      </section>
    </section>
  );
}
