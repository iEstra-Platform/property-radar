import { expect, test } from "@playwright/test";

test.describe("PropertyRadar discovery", () => {
  test("searches an isolated fixture and opens its separate detail page", async ({ page }) => {
    await page.goto("/properties");
    await expect(page.getByRole("heading", { level: 1, name: "Browse properties" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Browser fixture listing" })).toBeVisible();
    await expect(page.locator(".property-card").filter({ has: page.getByRole("link", { name: "Browser fixture listing", exact: true }) }).getByText(/Browser fixture source · Last checked/)).toBeVisible();

    await page.getByRole("link", { name: "Browser fixture listing" }).click();
    await expect(page).toHaveURL(/\/properties\/browser-fixture-property\?/);
    await expect(page.getByRole("heading", { level: 1, name: "Browser fixture listing" })).toBeVisible();
    await expect(page.getByRole("link", { name: "View original listing at Browser fixture source" })).toHaveAttribute("href", "https://example.com/browser-fixture");
    await expect(page.getByText("PRIVATE-FIXTURE-ADDRESS")).toHaveCount(0);
  });

  test("keeps the sale category filter and property search state usable", async ({ page }) => {
    await page.goto("/properties/for-sale");
    await expect(page.getByRole("heading", { level: 1, name: "Properties for sale" })).toBeVisible();
    await expect(page.getByLabel("Transaction")).toHaveValue("sale");
    await page.getByLabel("Search listings").fill("no matching fixture");
    await expect.poll(() => new URL(page.url()).searchParams.get("q")).toBe("no matching fixture");
    await expect(page.getByText("0 offers on this page")).toBeVisible();
  });

  test("does not present a failed request as zero offers", async ({ page }) => {
    await page.route("**/api/v1/properties?**", (route) => route.fulfill({ status: 503, contentType: "application/json", body: JSON.stringify({ message: "Temporarily unavailable" }) }));
    await page.goto("/properties");
    await expect(page.getByText("Offers unavailable")).toBeVisible();
    await expect(page.getByText("0 offers on this page")).toHaveCount(0);
    await expect(page.locator(".discovery-layout [role=alert]").last()).toBeVisible();
  });
});

test.describe("Condominium discovery accessibility and errors", () => {
  test("associates turnover dates with their visible labels", async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 900 });
    await page.goto("/condos");
    await expect(page.getByLabel("Target turnover from")).toHaveAttribute("type", "date");
    await expect(page.getByLabel("Target turnover to")).toHaveAttribute("type", "date");
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);
    expect(await page.locator(".condo-discovery").evaluate((element) => parseFloat(getComputedStyle(element).paddingLeft))).toBeGreaterThan(0);
  });

  test("does not present a failed request as zero developments", async ({ page }) => {
    await page.route("**/api/v1/condos?**", (route) => route.fulfill({ status: 503, contentType: "application/json", body: JSON.stringify({ message: "Temporarily unavailable" }) }));
    await page.goto("/condos");
    await expect(page.getByText("Developments unavailable")).toBeVisible();
    await expect(page.getByText("0 developments shown")).toHaveCount(0);
    await expect(page.locator(".condo-results [role=alert]")).toBeVisible();
  });
});

 test("homepage previews distinct Cebu fixture collections", async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/");
  const properties = page.getByRole("region", { name: "Properties in Cebu" });
  const condos = page.getByRole("region", { name: "Condo developments in Cebu" });
  await expect(properties.getByRole("link", { name: "Browser Cebu fixture listing" })).toHaveAttribute("href", /\/properties\/browser-cebu-fixture\?listing=/);
  await expect(properties.getByText("Image unavailable")).toBeVisible();
  await expect(condos.getByText("Project image unavailable")).toBeVisible();
  await expect(condos.getByText("Price not disclosed")).toBeVisible();
  await expect(condos.getByText("Unknown", { exact: true }).first()).toBeVisible();
  await expect(condos.getByRole("link", { name: /Browser Cebu fixture development/ })).toHaveAttribute("href", "/condos/browser-cebu-development");
  await expect(properties.getByRole("link", { name: "Browse properties" })).toHaveAttribute("href", "/properties?market=cebu");
  await expect(condos.getByRole("link", { name: "Browse condo developments" })).toHaveAttribute("href", "/condos?market=cebu");
  await page.screenshot({ path: "artifacts/phase12a/home-inventory-desktop.png", fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
  await page.screenshot({ path: "artifacts/phase12a/home-inventory-mobile.png", fullPage: true });
  await condos.getByRole("link", { name: /Browser Cebu fixture development/ }).click();
  await expect(page.getByRole("heading", { level: 1, name: "Browser Cebu fixture development" })).toBeVisible();
 });
