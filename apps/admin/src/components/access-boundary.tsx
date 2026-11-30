"use client";
import type { ReactNode } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  Alert,
  Box,
  Button,
  CircularProgress,
  Typography,
} from "@mui/material";
import { useSession } from "@propertyradar/api-client/react";
import { AdminShell } from "./admin-shell";
export function AccessBoundary({ children }: { children: ReactNode }) {
  const path = usePathname();
  const state = useSession();
  if (path === "/login" || path === "/security")
    return (
      <Box sx={{ p: 3, maxWidth: 600, mx: "auto", mt: 6 }}>{children}</Box>
    );
  if (!state.ready)
    return (
      <Box sx={{ p: 4 }}>
        <CircularProgress aria-label="Loading administration" />
      </Box>
    );
  if (state.error)
    return (
      <Alert
        severity="error"
        action={<Button onClick={state.reload}>Try again</Button>}
      >
        {state.error}
      </Alert>
    );
  if (!state.session?.authenticated)
    return (
      <Box sx={{ p: 4 }}>
        <Typography component="h1" variant="h1" gutterBottom>
          Sign in to administration
        </Typography>
        <Button
          component={Link}
          href={`/login?returnTo=${encodeURIComponent(path)}`}
        >
          Sign in
        </Button>
      </Box>
    );
  if (state.session.mfa_required)
    return (
      <Box sx={{ p: 4 }}>
        <Typography component="h1" variant="h1">
          Complete authentication
        </Typography>
        <Button component={Link} href="/security">
          {state.session.mfa_enrollment_required
            ? "Set up MFA"
            : "Enter authentication code"}
        </Button>
      </Box>
    );
  if (!state.session.email_verified)
    return (
      <Alert severity="warning">
        Verify your email using your account before continuing.
      </Alert>
    );
  if (
    !state.session.user?.roles.some((role) => role.privileged) ||
    !state.session.user.permissions.includes("admin.access")
  )
    return (
      <Alert severity="error">
        Your account does not have administration access.
      </Alert>
    );
  return (
    <AdminShell key={state.session.user.id} user={state.session.user} permissions={state.session.user.permissions}>
      {children}
    </AdminShell>
  );
}
