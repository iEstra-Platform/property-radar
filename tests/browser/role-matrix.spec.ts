import { expect, test } from "@playwright/test";
import { createHmac } from "node:crypto";

const axePath = "node_modules/.pnpm/axe-core@4.14.1/node_modules/axe-core/axe.min.js";

async function expectNoAxeViolations(page: import("@playwright/test").Page, label: string) {
  await expect.poll(() => page.title(), { message: `${label} should finish rendering its document title` }).not.toBe("");
  await page.addScriptTag({ path: axePath });
  const results = await page.evaluate(async () => {
    const axeApi = (window as Window & { axe: { run: (context: Document, options: object) => Promise<{ violations: Array<{ id: string; impact: string; description: string; nodes: Array<{ target: string[]; failureSummary: string }> }> }> } }).axe;
    return axeApi.run(document, { runOnly: { type: "tag", values: ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"] } });
  });
  expect(results.violations, `${label}: ${JSON.stringify(results.violations)}`).toEqual([]);
}

const password = "Browser-fixture-password-123!";
const enrolledMfaSecrets = new Map<string, string>();

function totp(secret: string): string {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
  let bits = "";
  for (const letter of secret) bits += alphabet.indexOf(letter).toString(2).padStart(5, "0");
  const bytes: number[] = [];
  for (let index = 0; index + 8 <= bits.length; index += 8) bytes.push(parseInt(bits.slice(index, index + 8), 2));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const digest = createHmac("sha1", Buffer.from(bytes)).update(counter).digest();
  const offset = digest[digest.length - 1]! & 15;
  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, "0");
}

async function signIn(page: import("@playwright/test").Page, email: string, origin = "http://127.0.0.1:3100") {
  await page.goto(`${origin}/login`);
  await page.getByLabel(/^Email address/).fill(email);
  await page.getByLabel(/^Password/).fill(password);
  await page.getByRole("button", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL(/\/(account|security|mfa)$/);
}

async function enrollMfaIfRequired(page: import("@playwright/test").Page, email: string) {
  const path = new URL(page.url()).pathname;
  if (path !== "/security" && path !== "/mfa") return;
  const stepUp = page.getByRole("button", { name: "Confirm authentication" });
  const setup = page.getByRole("button", { name: "Set up MFA" });
  if (await stepUp.isVisible().catch(() => false) && !await setup.isVisible().catch(() => false)) {
    const secret = enrolledMfaSecrets.get(email);
    expect(secret, `MFA secret must be available in test memory for ${email}`).toBeTruthy();
    const currentPassword = page.getByLabel(/^Current password/);
    if (await currentPassword.isVisible().catch(() => false)) await currentPassword.fill(password);
    await page.getByLabel(/^Authentication or recovery code/).fill(totp(secret!));
    await stepUp.click();
    await expect(stepUp).toBeHidden();
    return;
  }
  await page.getByLabel(/^Current password/).fill(password);
  await setup.click();
  const secret = await page.locator("code").first().textContent();
  expect(secret).toBeTruthy();
  enrolledMfaSecrets.set(email, secret!);
  await page.getByLabel(/^Authentication code/).fill(totp(secret!));
  await page.getByRole("button", { name: "Enable MFA" }).click();
  if (path === "/mfa") await page.getByRole("link", { name: "Continue to your account" }).click();
  else await page.getByRole("button", { name: "Continue to administration" }).click();
}

test.describe.serial("isolated authenticated catalog and billing matrix", () => {
  test("buyer can save public property and condo records with keyboard activation", async ({ page }) => {
    await signIn(page, "buyer@browser.example.test");
    await page.goto("/properties");
    const listing = page.getByRole("link", { name: "Browser fixture listing", exact: true });
    await expect(listing).toBeVisible();
    await listing.focus();
    await expect(listing).toBeFocused();
    await listing.press("Enter");
    await expect(page).toHaveURL(/\/properties\/browser-fixture-property/);
    await expect(page.getByRole("heading", { level: 1, name: "Browser fixture listing" })).toBeVisible();
    const saveProperty = page.getByRole("button", { name: "Save property" });
    await saveProperty.focus();
    await expect(saveProperty).toBeFocused();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("status")).toContainText("Property saved.");
    await page.goto("/account/saved-properties");
    await expect(page.getByRole("link", { name: "Browser fixture property" })).toBeVisible();

    await page.goto("/condos");
    await expect(page.getByRole("link", { name: "Browser Cebu fixture development" })).toBeVisible();
    const saveDevelopment = page.getByRole("button", { name: "Save development" }).first();
    await saveDevelopment.focus();
    await expect(saveDevelopment).toBeFocused();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("status")).toContainText("Development saved to your account.");
    await page.goto("/account/saved-developments");
    await expect(page.getByRole("link", { name: "Browser Cebu fixture development" })).toBeVisible();

    await page.goto("/account/billing");
    await expect(page.getByRole("heading", { level: 1, name: "Your subscription" })).toBeVisible();
    await expect(page.getByText("You do not have an active paid subscription.")).toBeVisible();
    const checkout = await page.request.get("/api/v1/billing/demo/availability", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(checkout.status()).toBe(200);
    expect((await checkout.json()).data.available).toBe(false);
  });

  test("finance account can read billing administration but not catalog administration", async ({ page }) => {
    await signIn(page, "finance@browser.example.test");
    await enrollMfaIfRequired(page, "finance@browser.example.test");
    const billing = await page.request.get("/api/v1/admin/billing/plans", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(billing.status()).toBe(200);
    const catalog = await page.request.get("/api/v1/admin/catalog/sources", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(catalog.status()).toBe(403);
    await page.goto("/account/billing");
    await expect(page.getByRole("heading", { level: 1, name: "Your subscription" })).toBeVisible();
  });

  test("platform administrator uses MFA and has read-only catalog/billing access with public account routes", async ({ page }) => {
    await signIn(page, "admin@browser.example.test");
    await enrollMfaIfRequired(page, "admin@browser.example.test");
    const sources = await page.request.get("/api/v1/admin/catalog/lookups/sources", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(sources.status()).toBe(200);
    const billingRead = await page.request.get("/api/v1/admin/billing/plans", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(billingRead.status()).toBe(200);
    const property = await page.request.get("/api/v1/properties/browser-fixture-property", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(property.status()).toBe(200);
    expect(JSON.stringify(await property.json())).not.toContain("PRIVATE-FIXTURE-ADDRESS");
    const condo = await page.request.get("/api/v1/condos/browser-cebu-development", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(condo.status()).toBe(200);

    await page.goto("http://127.0.0.1:3101/");
    await enrollMfaIfRequired(page, "admin@browser.example.test");
    const navigation = page.getByRole("navigation", { name: "Administration navigation" });
    const propertyGroup = navigation.getByRole("button", { name: "Property management" });
    await propertyGroup.focus();
    await page.keyboard.press("Enter");
    const sourcesLink = navigation.getByRole("link", { name: "Listing sources" });
    await sourcesLink.focus();
    await expect(sourcesLink).toBeFocused();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("heading", { level: 1, name: "Listing sources" })).toBeVisible();
    await expect(page.getByRole("row", { name: /Browser fixture source/ })).toBeVisible();
    await expect(page.getByRole("button", { name: "Refresh" })).toBeEnabled();
    await expectNoAxeViolations(page, "Console /catalog-sources");

    const billingGroup = navigation.getByRole("button", { name: "Billing" });
    await billingGroup.focus();
    await page.keyboard.press("Enter");
    const plans = navigation.getByRole("link", { name: "Plans" });
    await plans.focus();
    await expect(plans).toBeFocused();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("heading", { level: 1, name: "Plans" })).toBeVisible();
    await expect(page.getByRole("grid")).toBeVisible();
    await expect(page.getByRole("button", { name: "Refresh" })).toBeEnabled();
    await expectNoAxeViolations(page, "Console /billing/plans");

    await page.goto("http://127.0.0.1:3100/account/saved-properties");
    await expect(page.getByRole("heading", { level: 1, name: "Saved properties" })).toBeVisible();
    await page.goto("http://127.0.0.1:3100/account/billing");
    await expect(page.getByRole("heading", { level: 1, name: "Your subscription" })).toBeVisible();
  });

  test("buyer cannot read finance administration; public property and condo details stay available", async ({ page }) => {
    await signIn(page, "buyer@browser.example.test");
    const billing = await page.request.get("/api/v1/admin/billing/plans", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
    });
    expect(billing.status()).toBe(403);
    await page.goto("/properties/browser-fixture-property");
    await expect(page.getByRole("heading", { level: 1, name: "Browser fixture listing" })).toBeVisible();
    await page.goto("/condos/browser-cebu-development");
    await expect(page.getByRole("heading", { level: 1, name: "Browser Cebu fixture development" })).toBeVisible();
  });

  test("axe finds no WCAG 2.1 A/AA violations on public and buyer account screens", async ({ page }) => {
    for (const route of ["/", "/properties", "/condos"]) {
      await page.goto(route);
      await expectNoAxeViolations(page, route);
    }

    for (const [route, heading] of [
      ["/properties/browser-fixture-property", "Browser fixture listing"],
      ["/condos/browser-cebu-development", "Browser Cebu fixture development"],
      ["/pricing", "Plans"],
    ]) {
      await page.goto(route);
      await expect(page.getByRole("heading", { name: heading, level: 1 })).toBeVisible();
      await expectNoAxeViolations(page, route);
    }

    await signIn(page, "buyer@browser.example.test");
    for (const [route, heading] of [
      ["/account/saved-properties", "Saved properties"],
      ["/account/saved-developments", "Saved developments"],
      ["/account/billing", "Your subscription"],
    ]) {
      await page.goto(route);
      await expect(page.getByRole("heading", { level: 1, name: heading })).toBeVisible();
      await expectNoAxeViolations(page, route);
    }
  });

});
