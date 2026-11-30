"use client";
import { navigateSession } from "@propertyradar/api-client";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { Alert, Button, Stack, TextField, Typography } from "@mui/material";
import { api, errorMessage } from "@propertyradar/api-client";
import { loginSchema } from "@propertyradar/validation";
import type { ApiSuccess, IdentityState } from "@propertyradar/shared-types";
export function AdministrationLogin() {
  const { register, handleSubmit, formState } = useForm<{
    email: string;
    password: string;
  }>();
  const [error, setError] = useState("");
  return (
    <Stack
      component="form"
      spacing={2}
      onSubmit={handleSubmit(async (values) => {
        const parsed = loginSchema.safeParse(values);
        if (!parsed.success) {
          setError("Enter a valid email address and password.");
          return;
        }
        try {
          const { data } = await api<ApiSuccess<IdentityState>>("/auth/login", {
            method: "POST",
            body: JSON.stringify(parsed.data),
          });
          navigateSession(data.mfa_required ? "/security" : "/");
        } catch (error) {
          setError(errorMessage(error));
        }
      })}
    >
      <Typography component="h1" variant="h1">
        Sign in to administration
      </Typography>
      <TextField
        label="Email address"
        type="email"
        required
        autoComplete="email"
        {...register("email")}
      />
      <TextField
        label="Password"
        type="password"
        required
        autoComplete="current-password"
        {...register("password")}
      />
      {error && <Alert severity="error">{error}</Alert>}
      <Button
        type="submit"
        variant="contained"
        disabled={formState.isSubmitting}
      >
        Sign in
      </Button>
      <Button
        href={`${process.env.NEXT_PUBLIC_WEB_URL ?? "http://localhost:8080"}/forgot-password`}
      >
        Forgot password
      </Button>
    </Stack>
  );
}
