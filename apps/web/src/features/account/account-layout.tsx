"use client";
import { navigateSession } from "@propertyradar/api-client";
import type { ReactNode } from "react";
import Link from "next/link";
import { api, errorMessage } from "@propertyradar/api-client";
import { useSession } from "@propertyradar/api-client/react";
import { useState } from "react";
import { Button, Skeleton } from "../../components/atoms";
export function AccountLayout({ children }: { children: ReactNode }) {
  const { session, ready, error, reload } = useSession();
  const [feedback, setFeedback] = useState("");
  if (!ready) return <Skeleton label="Loading account" />;
  if (error)
    return (
      <section className="account-panel">
        <h1>Unable to load account</h1>
        <p role="alert">{error}</p>
        <Button onClick={reload}>Try again</Button>
      </section>
    );
  if (!session?.authenticated)
    return (
      <section className="account-panel">
        <h1>Sign in to your account</h1>
        <Link
          href={`/login?returnTo=${encodeURIComponent(typeof location === "undefined" ? "/account" : location.pathname + location.search)}`}
        >
          Sign in
        </Link>
      </section>
    );
  if (session.mfa_required)
    return (
      <section className="account-panel">
        <h1>Complete authentication</h1>
        <Link href="/mfa">
          {session.mfa_enrollment_required
            ? "Set up MFA"
            : "Enter authentication code"}
        </Link>
      </section>
    );
  return (
    <div className="account-layout">
      <aside>
        <h2>Your account</h2>
        <nav aria-label="Account navigation">
          {[
            ["/account", "Account settings"],
            ["/account/security", "Security settings"],
            ["/account/saved-properties", "Saved properties"],
            ["/account/saved-developments", "Saved developments"],
            ["/account/saved-searches", "Saved searches"],
            ["/account/notifications", "Notification preferences"],
            ["/account/marketing-preferences", "Email preferences"],
            ["/account/organizations", "Organizations"],
            ["/account/business", "Business portal"],
            ["/account/billing", "Current plan"],
            ["/account/billing/invoices", "Billing history"],
            ["/account/billing/payments", "Payment history"],
            ["/account/activity", "Account activity"],
          ].map(([href, label]) => (
            <Link key={href} href={href!}>
              {label}
            </Link>
          ))}
        </nav>
        <Button
          onClick={async () => {
            try {
              await api("/auth/logout", { method: "POST" });
              navigateSession("/login");
            } catch (error) {
              setFeedback(errorMessage(error));
            }
          }}
        >
          Sign out
        </Button>
      </aside>
      <div>
        {!session.email_verified && (
          <section className="account-notice">
            <h2>Verify your email address</h2>
            <p>Verification is required to use organizations.</p>
            <Button
              onClick={async () => {
                try {
                  await api("/auth/email/verification-notification", {
                    method: "POST",
                  });
                  setFeedback("Verification email requested.");
                } catch (error) {
                  setFeedback(errorMessage(error));
                }
              }}
            >
              Send verification email
            </Button>
          </section>
        )}
        {feedback && <p role="status">{feedback}</p>}
        {children}
      </div>
    </div>
  );
}
