"use client";
import { navigateSession } from "@propertyradar/api-client";
import { useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useForm } from "react-hook-form";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData } from "@propertyradar/api-client/react";
import {
  loginSchema,
  recoverySchema,
  registrationSchemaFor,
  resetPasswordSchemaFor,
} from "@propertyradar/validation";
import type {
  ApiSuccess,
  IdentityState,
  Message,
} from "@propertyradar/shared-types";
import { Button, Input } from "../../components/atoms";
type Mode = "login" | "register" | "forgot-password" | "reset-password";
const labels = {
  login: "Sign in",
  register: "Create account",
  "forgot-password": "Reset your password",
  "reset-password": "Choose a new password",
};
export function AuthForm({ mode }: { mode: Mode }) {
  const params = useSearchParams();
  const options =
    useApiData<ApiSuccess<{ password_minimum: number }>>("/auth/options");
  const form = useForm<Record<string, string>>({
    defaultValues: {
      email: params.get("email") ?? "",
      token: params.get("token") ?? "",
    },
  });
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const fields =
    mode === "register"
      ? ["name", "email", "password", "password_confirmation"]
      : mode === "forgot-password"
        ? ["email"]
        : mode === "reset-password"
          ? ["email", "password", "password_confirmation"]
          : ["email", "password"];
  async function submit(values: Record<string, string>) {
    setError("");
    const minimum = options.data?.data.password_minimum;
    if ((mode === "register" || mode === "reset-password") && !minimum) {
      setError("Password requirements could not be loaded. Try again.");
      return;
    }
    const schema =
      mode === "login"
        ? loginSchema
        : mode === "register"
          ? registrationSchemaFor(minimum!)
          : mode === "reset-password"
            ? resetPasswordSchemaFor(minimum!)
            : recoverySchema;
    const result = schema.safeParse(values);
    if (!result.success) {
      result.error.issues.forEach((issue) =>
        form.setError(String(issue.path[0]), { message: issue.message }),
      );
      return;
    }
    try {
      const { data } = await api<ApiSuccess<IdentityState & Message>>(
        `/auth/${mode}`,
        { method: "POST", body: JSON.stringify(result.data) },
      );
      if (mode === "login" || mode === "register") {
        const requested = params.get("returnTo");
        const target =
          requested?.startsWith("/") &&
          !requested.startsWith("//") &&
          !requested.includes("\\")
            ? requested
            : "/account";
        navigateSession(data.mfa_required ? "/mfa" : target);
      } else {
        setMessage(data.message);
        form.resetField("password");
        form.resetField("password_confirmation");
      }
    } catch (error) {
      setError(errorMessage(error));
    }
  }
  return (
    <section className="account-panel">
      <p className="eyebrow">YOUR PROPERTYRADAR ACCOUNT</p>
      <h1>{labels[mode]}</h1>
      {mode === "forgot-password" && (
        <p>Enter your email address to request a reset link.</p>
      )}
      <form className="account-form" onSubmit={form.handleSubmit(submit)}>
        {fields.map((field) => (
          <div key={field}>
            <label htmlFor={`auth-${field}`}>
              {field === "password_confirmation"
                ? "Confirm password"
                : field === "name"
                  ? "Name"
                  : field === "email"
                    ? "Email address"
                    : "Password"}
            </label>
            <Input
              id={`auth-${field}`}
              type={
                field.includes("password")
                  ? "password"
                  : field === "email"
                    ? "email"
                    : "text"
              }
              autoComplete={
                field === "password_confirmation" ||
                (field === "password" && mode !== "login")
                  ? "new-password"
                  : field === "password"
                    ? "current-password"
                    : field === "email"
                      ? "email"
                      : "name"
              }
              required
              maxLength={
                field.includes("password") ? 128 : field === "email" ? 254 : 120
              }
              {...form.register(field)}
            />
            {form.formState.errors[field] && (
              <p role="alert">{form.formState.errors[field]?.message}</p>
            )}
          </div>
        ))}
        {mode === "reset-password" && (
          <input type="hidden" {...form.register("token")} />
        )}
        {(mode === "register" || mode === "reset-password") && (
          <p>
            Use at least{" "}
            {options.data?.data.password_minimum ?? "the required number of"}{" "}
            characters.
          </p>
        )}
        {(error || options.error) && (
          <p role="alert">{error || options.error}</p>
        )}
        {message && <p role="status">{message}</p>}
        <Button
          type="submit"
          disabled={
            form.formState.isSubmitting ||
            ((mode === "register" || mode === "reset-password") &&
              !options.ready)
          }
        >
          {mode === "forgot-password" ? "Send reset link" : labels[mode]}
        </Button>
      </form>
      <nav className="account-links" aria-label="Account access">
        <Link href="/login">Sign in</Link>
        <Link href="/register">Create account</Link>
        <Link href="/forgot-password">Forgot password</Link>
      </nav>
    </section>
  );
}
