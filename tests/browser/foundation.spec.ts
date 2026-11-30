import { test, expect } from "@playwright/test";

test("public discovery navigation and search preserve product intent", async ({
  page,
}) => {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "A clearer view ofthe property market.",
  );
  await page.getByLabel("Location or property name").fill("Cebu");
  await page.getByLabel("Explore", { exact: true }).selectOption("condo-radar");
  await page.getByRole("button", { name: "Search", exact: true }).click();
  await expect(page).toHaveURL(/application=condo-radar/);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "New developments",
  );
  await expect(page.getByRole("heading", { level: 2 })).toContainText(
    "No published results",
  );
  await expect(page.getByLabel("Location or property name")).toHaveValue(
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
