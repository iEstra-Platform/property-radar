"use client";
import { useState } from "react";
import Link from "next/link";
import { navigateSession } from "@propertyradar/api-client";
import {
  Alert,
  Button,
  Stack,
  TextField,
  Typography,
  Box,
} from "@mui/material";
import { useMfaFlow, useSession } from "@propertyradar/api-client/react";
import { api, errorMessage } from "@propertyradar/api-client";
export function AdministrationSecurity() {
  const session = useSession();
  const mfa = useMfaFlow();
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [confirmed, setConfirmed] = useState(false);
  const [feedback, setFeedback] = useState("");
  if (!session.ready) return <p>Loading authentication…</p>;
  if (!session.session?.authenticated)
    return (
      <Button component={Link} href="/login">
        Sign in
      </Button>
    );
  const enroll = session.session.mfa_enrollment_required;
  const enabled = !enroll;
  return (
    <Stack spacing={3}>
      <Typography component="h1" variant="h1">
        Confirm your identity
      </Typography>
      <Typography>
        MFA is required for privileged administration. Use an authenticator app
        or a recovery code.
      </Typography>
      {mfa.error && <Alert severity="error">{mfa.error}</Alert>}
      {feedback && <Alert>{feedback}</Alert>}
      {mfa.message && <Alert severity="success">{mfa.message}</Alert>}
      {enroll && !mfa.setup && !confirmed && (
        <Stack
          component="form"
          spacing={2}
          onSubmit={async (event) => {
            event.preventDefault();
            if (await mfa.enroll(password)) setPassword("");
          }}
        >
          <TextField
            label="Current password"
            type="password"
            autoComplete="current-password"
            required
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
          <Button type="submit" disabled={mfa.pending} variant="contained">
            Set up MFA
          </Button>
        </Stack>
      )}
      {mfa.setup && (
        <>
          <Typography>
            Add a time-based account in your authenticator using this private
            setup key.
          </Typography>
          <Box
            component="code"
            sx={{
              overflowWrap: "anywhere",
              p: 2,
              border: 1,
              borderColor: "divider",
            }}
          >
            {mfa.setup.secret}
          </Box>
          <Stack
            component="form"
            spacing={2}
            onSubmit={async (event) => {
              event.preventDefault();
              if (await mfa.confirm(code)) {
                setConfirmed(true);
                setCode("");
              }
            }}
          >
            <TextField
              label="Authentication code"
              autoComplete="one-time-code"
              required
              value={code}
              onChange={(event) => setCode(event.target.value)}
            />
            <Button type="submit" disabled={mfa.pending} variant="contained">
              Enable MFA
            </Button>
          </Stack>
        </>
      )}
      {enabled && !confirmed && (
        <Stack
          component="form"
          spacing={2}
          onSubmit={async (event) => {
            event.preventDefault();
            try {
              if (password)
                await api("/auth/confirm-password", {
                  method: "POST",
                  body: JSON.stringify({ password }),
                });
              if (await mfa.challenge(code)) setConfirmed(true);
            } catch (error) {
              setFeedback(errorMessage(error));
            }
          }}
        >
          <TextField
            label="Current password"
            type="password"
            autoComplete="current-password"
            helperText="Required to renew authorization for sensitive changes."
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
          <TextField
            label="Authentication or recovery code"
            autoComplete="one-time-code"
            required
            value={code}
            onChange={(event) => setCode(event.target.value)}
          />
          <Button type="submit" disabled={mfa.pending} variant="contained">
            Confirm authentication
          </Button>
        </Stack>
      )}
      {mfa.codes.length > 0 && (
        <>
          <Typography>
            Save these recovery codes. Each works once and will not be displayed
            again.
          </Typography>
          <Box component="ul">
            {mfa.codes.map((value) => (
              <li key={value}>
                <code>{value}</code>
              </li>
            ))}
          </Box>
        </>
      )}
      {confirmed && (
        <Button onClick={() => navigateSession("/")} variant="contained">
          Continue to administration
        </Button>
      )}
    </Stack>
  );
}
