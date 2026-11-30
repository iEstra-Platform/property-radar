import { test, expect } from "@playwright/test";

test("public discovery navigation and search preserve product intent", async ({
  page,
}) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "Find property.See the bigger picture.",
  );
  await page.getByLabel("Property or project name").fill("Cebu");
  await page.getByLabel("I’m looking to").selectOption("condos");
  await page.getByRole("button", { name: "Search", exact: true }).click();
  await expect(page).toHaveURL(/\/condos\?q=Cebu/);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "Condominium developments",
  );
  await expect(page.getByLabel("Search developments")).toHaveValue(
    "Cebu",
  );
  expect(errors).toEqual([]);
});

test("invalid search is handled safely", async ({ page }) => {
  await page.goto("/search?application=invalid");
  await expect(
    page.getByRole("heading", { name: "Check your search" }),
  ).toBeVisible();
  await page.getByRole("link", { name: "Return home" }).click();
  await expect(page).toHaveURL("/");
});

test("homepage modes reach real discovery routes and mobile navigation closes with Escape", async ({ page }) => {
  for (const [mode, route] of [["buy", "/properties/for-sale"], ["rent", "/properties/for-rent"], ["foreclosed", "/properties/foreclosed"]]) {
    await page.goto("/");
    await page.getByLabel("I’m looking to").selectOption(mode!);
    await page.getByLabel("Property or project name").fill("Cebu");
    await page.getByRole("button", { name: "Search", exact: true }).click();
    await expect.poll(() => new URL(page.url()).pathname).toBe(route);
    await expect(page.getByLabel("Search listings")).toHaveValue("Cebu");
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/");
  const menu = page.locator("#mobile-nav-button");
  await menu.click();
  await expect(menu).toHaveAttribute("aria-expanded", "true");
  await page.keyboard.press("Escape");
  await expect(menu).toHaveAttribute("aria-expanded", "false");
  await expect(menu).toBeFocused();
  await page.goto("/properties");
  await page.getByRole("button", { name: "Filters" }).click();
  await expect(page.getByRole("dialog", { name: "Property filters" })).toBeVisible();
  await page.screenshot({ path: "artifacts/phase11/after-mobile-property-filters.png", fullPage: true });
  await page.keyboard.press("Escape");
  await expect(page.getByRole("dialog", { name: "Property filters" })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Filters" })).toBeFocused();
});

test("captures representative redesigned public pages", async ({ page }) => {
  for (const [name, path] of [["home", "/"], ["properties", "/properties"], ["property-detail", "/properties/browser-fixture-property"], ["condos", "/condos"], ["comparison", "/properties/compare"], ["market", "/intelligence/market"], ["calculators", "/intelligence/calculators"], ["pricing", "/pricing"], ["login", "/login"]]) {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(path!);
    await page.screenshot({ path: `artifacts/phase11/after-desktop-${name}.png`, fullPage: true });
  }
  await page.setViewportSize({ width: 390, height: 844 });
  for (const [name, path] of [["home", "/"], ["properties", "/properties"], ["condos", "/condos"], ["login", "/login"]]) {
    await page.goto(path!);
    await page.screenshot({ path: `artifacts/phase11/after-mobile-${name}.png`, fullPage: true });
  }
});

test("public and administration layouts fit mobile viewports", async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/");
  await expect(page.getByRole("search")).toBeVisible();
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
  ).toBe(true);
  await page.screenshot({
    path: "artifacts/public-mobile.png",
    fullPage: true,
  });
  await page.goto("http://127.0.0.1:3101");
  await expect(
    page.getByRole("heading", { name: "Sign in to administration" }),
  ).toBeVisible();
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
  ).toBe(true);
});

test("desktop public and administration shells render without runtime errors", async ({
  page,
}) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto("/");
  await page.screenshot({
    path: "artifacts/public-desktop.png",
    fullPage: true,
  });
  await page.goto("http://127.0.0.1:3101");
  await expect(
    page.getByRole("heading", { name: "Sign in to administration" }),
  ).toBeVisible();
  await page.screenshot({
    path: "artifacts/admin-desktop.png",
    fullPage: true,
  });
  expect(errors).toEqual([]);
});
