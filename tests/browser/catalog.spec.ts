import { expect, test } from "@playwright/test";

test.describe("PropertyRadar discovery", () => {
  test("searches an isolated fixture and opens its separate detail page", async ({ page }) => {
    await page.goto("/properties");
    await expect(page.getByRole("heading", { level: 1, name: "Browse properties" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Browser fixture listing" })).toBeVisible();
    await expect(page.locator(".property-card").getByText(/Browser fixture source · Last checked/)).toBeVisible();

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
});
