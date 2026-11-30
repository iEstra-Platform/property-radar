"use client";
import type { HTMLInputTypeAttribute } from "react";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { api, errorMessage } from "@propertyradar/api-client";
import type { ApiSuccess, Message } from "@propertyradar/shared-types";
import { Button, Input, Select } from "../../components/atoms";
export interface Field {
  name: string;
  label: string;
  type?: HTMLInputTypeAttribute;
  required?: boolean;
  options?: { value: string; label: string }[];
}
export function RequestForm({
  title,
  path,
  method = "POST",
  fields,
  initial = {},
  submitLabel = "Save changes",
  onSuccess,
  transform,
}: {
  title?: string;
  path: string;
  method?: string;
  fields: Field[];
  initial?: Record<string, string>;
  submitLabel?: string;
  onSuccess?: (data: Record<string, unknown>) => void;
  transform?: (values: Record<string, string>) => Record<string, unknown>;
}) {
  const form = useForm<Record<string, string>>({ defaultValues: initial });
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  async function submit(values: Record<string, string>) {
    setError("");
    setMessage("");
    try {
      const { data } = await api<ApiSuccess<Message & Record<string, unknown>>>(
        path,
        {
          method,
          body: JSON.stringify(transform ? transform(values) : values),
        },
      );
      setMessage(data.message ?? "Saved.");
      fields
        .filter((field) => field.type === "password")
        .forEach((field) => form.resetField(field.name));
      onSuccess?.(data);
    } catch (error) {
      setError(errorMessage(error));
    }
  }
  return (
    <form className="account-form" onSubmit={form.handleSubmit(submit)}>
      {title && <h2>{title}</h2>}
      {fields.map((field) => (
        <div key={field.name}>
          <label htmlFor={`${path}-${field.name}`}>{field.label}</label>
          {field.options ? (
            <Select
              id={`${path}-${field.name}`}
              {...form.register(field.name)}
              required={field.required !== false}
            >
              {field.options.map((option) => (
                <option value={option.value} key={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          ) : (
            <Input
              id={`${path}-${field.name}`}
              type={field.type ?? "text"}
              maxLength={field.type === "password" ? 128 : 1000}
              autoComplete={
                field.type === "password"
                  ? field.name === "password_confirmation"
                    ? "new-password"
                    : "current-password"
                  : "off"
              }
              required={field.required !== false}
              {...form.register(field.name)}
            />
          )}
        </div>
      ))}
      {error && <p role="alert">{error}</p>}
      {message && <p role="status">{message}</p>}
      <Button disabled={form.formState.isSubmitting} type="submit">
        {submitLabel}
      </Button>
    </form>
  );
}
