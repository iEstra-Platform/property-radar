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
