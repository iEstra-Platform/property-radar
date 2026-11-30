import { describe, it, expect } from "vitest";
import {
  discoverySchema,
  gridQuerySchema,
  registrationSchemaFor,
  resetPasswordSchemaFor,
} from "./index";
describe("input bounds", () => {
  it("rejects oversized and array queries", () => {
    expect(discoverySchema.safeParse({ q: "x".repeat(121) }).success).toBe(
      false,
    );
    expect(discoverySchema.safeParse({ q: ["x"] }).success).toBe(false);
  });
  it("rejects unsupported apps and unbounded pages", () => {
    expect(discoverySchema.safeParse({ application: "admin" }).success).toBe(
      false,
    );
    expect(gridQuerySchema.safeParse({ per_page: 101 }).success).toBe(false);
  });
});
it("uses configured password requirements and requires confirmation for registration and recovery", () => {
  const input = {
    name: "Buyer",
    email: "Buyer@EXAMPLE.test",
    password: "a".repeat(16),
    password_confirmation: "a".repeat(16),
  };
  expect(registrationSchemaFor(16).parse(input).email).toBe(
    "buyer@example.test",
  );
  expect(registrationSchemaFor(20).safeParse(input).success).toBe(false);
  expect(
    resetPasswordSchemaFor(16).safeParse({
      ...input,
      token: "test-only",
      password_confirmation: "different",
    }).success,
  ).toBe(false);
});
