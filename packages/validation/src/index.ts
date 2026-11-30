import { z } from "zod";
export const discoverySchema = z.object({
  q: z.string().trim().max(120).default(""),
  application: z
    .enum(["property-radar", "condo-radar"])
    .default("property-radar"),
});
export const gridQuerySchema = z.object({
  page: z.coerce.number().int().min(1).max(1000).default(1),
  per_page: z.coerce.number().int().min(1).max(100).default(25),
});

const email = z
  .email()
  .max(254)
  .transform((value) => value.toLowerCase());
export const loginSchema = z.object({
  email,
  password: z.string().min(1).max(128),
});
export const registrationSchemaFor = (minimum: number) =>
  z
    .object({
      name: z.string().trim().min(1).max(120),
      email,
      password: z.string().min(minimum).max(128),
      password_confirmation: z.string(),
    })
    .refine((value) => value.password === value.password_confirmation, {
      path: ["password_confirmation"],
      message: "Passwords must match.",
    });
export const recoverySchema = z.object({ email });
export const resetPasswordSchemaFor = (minimum: number) =>
  z
    .object({
      email,
      token: z.string().min(1).max(200),
      password: z.string().min(minimum).max(128),
      password_confirmation: z.string(),
    })
    .refine((value) => value.password === value.password_confirmation, {
      path: ["password_confirmation"],
      message: "Passwords must match.",
    });

export function pesoToMinor(value: string): number | null {
  const clean = value.trim();
  if (!clean) return null;
  if (!/^\d{1,12}(\.\d{1,2})?$/.test(clean))
    throw new Error("Enter a peso amount with at most two decimal places.");
  const [whole, fraction = ""] = clean.split(".");
  const minor = BigInt(whole!) * 100n + BigInt(fraction.padEnd(2, "0"));
  if (minor > 900000000000000n)
    throw new Error("The amount exceeds the supported limit.");
  return Number(minor);
}
export function minorToPeso(value: number | string | null | undefined): string {
  if (value == null || value === "") return "";
  const minor = BigInt(value);
  return `${minor / 100n}.${(minor % 100n).toString().padStart(2, "0")}`;
}
export function moneyLabel(value: number | string | null | undefined): string {
  if (value == null || value === "") return "Price unknown";
  const minor = BigInt(value);
  return `₱${(minor / 100n).toLocaleString("en-PH")}.${(minor % 100n).toString().padStart(2, "0")}`;
}
