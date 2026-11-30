"use client";
import { useState } from "react";
import Link from "next/link";
import { useMfaFlow, useSession } from "@propertyradar/api-client/react";
import { Button, Input } from "../../components/atoms";
export function MfaManager({
  enabled = false,
  challenge = false,
  privileged = false,
}: {
  enabled?: boolean;
  challenge?: boolean;
  privileged?: boolean;
}) {
  const mfa = useMfaFlow();
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [active, setActive] = useState(enabled);
  const [verified, setVerified] = useState(false);
  return (
    <section className="account-section">
      <h2>Multi-factor authentication</h2>
      <p>
        Use an authenticator app. Recovery codes let you sign in if you lose
        access to your app.
      </p>
      {mfa.error && <p role="alert">{mfa.error}</p>}
      {mfa.message && <p role="status">{mfa.message}</p>}
      {challenge && !verified ? (
        <form
          className="account-form"
          onSubmit={async (event) => {
            event.preventDefault();
            if (await mfa.challenge(code)) {
              setVerified(true);
              setCode("");
            }
          }}
        >
          <label htmlFor="mfa-code">Authentication or recovery code</label>
          <Input
            id="mfa-code"
            autoComplete="one-time-code"
            value={code}
            onChange={(event) => setCode(event.target.value)}
            required
            maxLength={32}
          />
          <Button disabled={mfa.pending}>Confirm authentication</Button>
        </form>
      ) : (
        <>
          {!active && !mfa.setup && (
            <form
              className="account-form"
              onSubmit={async (event) => {
                event.preventDefault();
                if (await mfa.enroll(password)) setPassword("");
              }}
            >
              <label htmlFor="mfa-password">Current password</label>
              <Input
                id="mfa-password"
                type="password"
                autoComplete="current-password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                required
              />
              <Button disabled={mfa.pending}>Set up MFA</Button>
            </form>
          )}
          {mfa.setup && (
            <div>
              <p>
                Add a time-based account in your authenticator app using this
                setup key. Keep it private.
              </p>
              <code className="secret-key">{mfa.setup.secret}</code>
              <form
                className="account-form"
                onSubmit={async (event) => {
                  event.preventDefault();
                  if (await mfa.confirm(code)) {
                    setActive(true);
                    setVerified(true);
                    setCode("");
                  }
                }}
              >
                <label htmlFor="enrollment-code">Authentication code</label>
                <Input
                  id="enrollment-code"
                  autoComplete="one-time-code"
                  inputMode="numeric"
                  value={code}
                  onChange={(event) => setCode(event.target.value)}
                  required
                  maxLength={6}
                />
                <Button disabled={mfa.pending}>Enable MFA</Button>
              </form>
            </div>
          )}
          {active && !challenge && (
            <>
              <p>
                MFA is enabled.
                {privileged
                  ? " It is required for your administration access."
                  : ""}
              </p>
              <form
                className="account-form"
                onSubmit={async (event) => {
                  event.preventDefault();
                  await mfa.regenerate(password);
                  setPassword("");
                }}
              >
                <label htmlFor="recovery-password">Current password</label>
                <Input
                  id="recovery-password"
                  type="password"
                  autoComplete="current-password"
                  required
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                />
                <Button disabled={mfa.pending}>Replace recovery codes</Button>
              </form>
              {!privileged && (
                <form
                  className="account-form"
                  onSubmit={async (event) => {
                    event.preventDefault();
                    if (await mfa.disable(password, code)) {
                      setActive(false);
                      setPassword("");
                      setCode("");
                    }
                  }}
                >
                  <h3>Disable MFA</h3>
                  <label htmlFor="disable-password">Current password</label>
                  <Input
                    id="disable-password"
                    type="password"
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                  />
                  <label htmlFor="disable-code">
                    Authentication or recovery code
                  </label>
                  <Input
                    id="disable-code"
                    autoComplete="one-time-code"
                    required
                    maxLength={32}
                    value={code}
                    onChange={(event) => setCode(event.target.value)}
                  />
                  <Button disabled={mfa.pending}>Disable MFA</Button>
                </form>
              )}
            </>
          )}
        </>
      )}
      {mfa.codes.length > 0 && (
        <section className="recovery-codes">
          <h3>Save these recovery codes</h3>
          <p>
            Each code works once. These codes will not be displayed again after
            you leave.
          </p>
          <ul>
            {mfa.codes.map((value) => (
              <li key={value}>
                <code>{value}</code>
              </li>
            ))}
          </ul>
          <Button onClick={mfa.hideCodes}>Hide recovery codes</Button>
        </section>
      )}
      {verified && <Link href="/account">Continue to your account</Link>}
    </section>
  );
}
export function MfaPage() {
  const { session, ready, error } = useSession();
  if (!ready) return <p>Loading authentication…</p>;
  if (!session?.authenticated)
    return (
      <section className="account-panel">
        <h1>Sign in first</h1>
        <Link href="/login">Sign in</Link>
        {error && <p role="alert">{error}</p>}
      </section>
    );
  return (
    <section className="account-panel">
      <h1>Confirm your identity</h1>
      <MfaManager
        challenge={session.mfa_required && !session.mfa_enrollment_required}
        privileged={session.mfa_enrollment_required}
        enabled={session.user?.mfa_enabled}
      />
    </section>
  );
}
