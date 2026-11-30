"use client";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import Link from "next/link";
import { api, errorMessage } from "@propertyradar/api-client";
import { useSession } from "@propertyradar/api-client/react";
import { Button } from "../../components/atoms";
export function VerifyEmail() {
  const params = useSearchParams();
  const { session, ready } = useSession();
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const path = params.get("verification_url");
  const valid =
    path?.startsWith("/api/v1/auth/email/verify/") &&
    !path.includes("\\") &&
    !path.includes("://");
  return (
    <section className="account-panel">
      <h1>Verify your email address</h1>
      {!ready ? (
        <p>Loading account…</p>
      ) : !session?.authenticated ? (
        <Link
          href={`/login?returnTo=${encodeURIComponent("/verify-email?" + params.toString())}`}
        >
          Sign in to verify your email
        </Link>
      ) : valid ? (
        <Button
          disabled={pending}
          onClick={async () => {
            setPending(true);
            try {
              await api(path!.slice("/api/v1".length));
              setMessage("Your email address is verified.");
              history.replaceState(null, "", "/verify-email");
            } catch (error) {
              setError(errorMessage(error));
            } finally {
              setPending(false);
            }
          }}
        >
          Verify email address
        </Button>
      ) : (
        <p>Use the verification link sent to your email address.</p>
      )}
      {error && <p role="alert">{error}</p>}
      {message && (
        <p role="status">
          {message} <Link href="/account">Continue to your account</Link>
        </p>
      )}
    </section>
  );
}
