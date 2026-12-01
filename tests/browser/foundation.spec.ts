import { test, expect } from "@playwright/test";
import { readFile } from "node:fs/promises";

test("public and administration favicons resolve to the approved image", async ({ request }) => {
  const icon = await readFile("apps/web/public/favicon.ico");
  for (const origin of ["http://127.0.0.1:3100", "http://127.0.0.1:3101"]) {
    const response = await request.get(`${origin}/favicon.ico`);
    expect(response.ok()).toBeTruthy();
    expect(response.headers()["content-type"]).toContain("image/x-icon");
    expect(await response.body()).toEqual(icon);
  }
});

test("public discovery navigation and search preserve product intent", async ({
  page,
}) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "Find property. See the bigger picture.",
  );
  await page.getByLabel("Property or project name").fill("Cebu");
  await page.getByLabel("New developments", { exact: true }).check();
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
  for (const [mode, route] of [["Buy", "/properties/for-sale"], ["Rent", "/properties/for-rent"], ["Foreclosures", "/properties/foreclosed"]]) {
    await page.goto("/");
    await page.getByLabel(mode!, { exact: true }).check();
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

test("homepage location selection uses the existing city identifier", async ({page}) => {
  await page.goto("/");
  await page.getByLabel("Find a location").fill("Browser fixture city");
  await page.getByRole("button", {name:"Search",exact:true}).click();
  await expect(page.getByRole("alert").filter({hasText:"Select a matching city"})).toBeVisible();
  const cityOption = page.getByRole("option", {name:/Browser fixture city.*Browser fixture region/});
  await expect(cityOption).toBeAttached();
  const city=await cityOption.getAttribute("value");
  await page.getByRole("combobox", {name:"Location", exact:true}).selectOption(city!);
  await page.getByRole("button", {name:"Search",exact:true}).click();
  await expect.poll(()=>new URL(page.url()).searchParams.get("location")).toBe(city);
  await expect(page.getByRole("link", {name:"Browser fixture listing"})).toBeVisible();
  await page.goto("/");
  await page.getByLabel("New developments", {exact:true}).check();
  await page.getByLabel("Find a location").fill("Browser fixture city");
  await expect(page.getByRole("option", {name:/Browser fixture city.*Browser fixture region/})).toBeAttached();
  await page.getByRole("combobox", {name:"Location", exact:true}).selectOption(city!);
  await page.getByRole("button", {name:"Search",exact:true}).click();
  await expect.poll(()=>new URL(page.url()).searchParams.get("city")).toBe(city);
});

test("homepage remembers an explicitly selected city and clears it", async ({page}) => {
  await page.goto("/");
  await page.getByRole("button", {name:"Choose location"}).click();
  const picker = page.getByRole("region", {name:"Location"});
  await picker.getByLabel("Find a location").fill("Liloan");
  const option = picker.getByRole("option", {name:/Liloan.*Cebu/});
  await expect(option).toBeAttached();
  const id = await option.getAttribute("value");
  expect(id).toMatch(/^[0-9a-hjkmnp-tv-z]{26}$/i);
  await picker.getByLabel("Location", {exact:true}).selectOption(id!);
  await expect(page.getByRole("heading", {name:"Properties in Liloan"})).toBeVisible();
  await expect(page.getByRole("link", {name:"Browse properties", exact:true}).first()).toHaveAttribute("href", `/properties?location=${id}`);
  await page.reload();
  await expect(page.getByRole("heading", {name:"Properties in Liloan"})).toBeVisible();
  await page.getByRole("button", {name:"Clear location"}).click();
  await expect(page.getByRole("heading", {name:"Browse properties", exact:true})).toBeVisible();
});

test("geolocation denial leaves city selection available and announces a fallback", async ({page, context}) => {
  await context.grantPermissions([], {origin: "http://127.0.0.1:3100"});
  await page.goto("/");
  await page.getByRole("button", {name: "Use my location"}).click();
  await expect(page.getByRole("status").filter({hasText: "Location permission was denied or timed out"})).toBeVisible();
  await page.getByRole("button", {name: "Choose location"}).click();
  await expect(page.getByRole("region", {name: "Location"}).getByLabel("Find a location")).toBeVisible();
  await expect(page.getByRole("button", {name: "Choose location"})).toBeFocused();
});

test("duplicate city names are distinguishable and selectable by keyboard", async ({page}) => {
  await page.goto("/");
  await page.getByRole("button", {name: "Choose location"}).click();
  const picker = page.getByRole("region", {name: "Location"});
  const search = picker.getByLabel("Find a location");
  await search.focus();
  await page.keyboard.type("Browser fixture city");
  const options = picker.getByRole("option", {name: /Browser fixture city/});
  await expect(options).toHaveCount(2);
  const select = picker.getByRole("combobox", {name: "Location"});
  await expect(select.getByRole("option", {name: /Browser fixture city.*Browser fixture region/})).toHaveCount(1);
  await expect(select.getByRole("option", {name: /Browser fixture city.*Browser alternate fixture province/})).toHaveCount(1);
  await select.focus();
  await page.keyboard.press("ArrowDown");
  await page.keyboard.press("Enter");
  await expect(select).not.toHaveValue("");
  const id = await select.inputValue();
  expect(id).toMatch(/^[0-9a-hjkmnp-tv-z]{26}$/i);
  await expect(page.getByRole("heading", {name: "Properties in Browser fixture city"})).toBeVisible();
  await expect(select).toBeFocused();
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
