import { test, expect, type APIRequestContext } from "@playwright/test";
import { createHmac } from "node:crypto";
const organizationName = `Browser organization fixture ${Date.now()}`;
const password = "Browser-fixture-password-123!";
async function mailLink(
  request: APIRequestContext,
  email: string,
  path: string,
): Promise<string> {
  let id = "";
  await expect
    .poll(
      async () => {
        const response = await request.get(
          "http://127.0.0.1:8025/api/v1/search",
          { params: { query: `to:${email}` } },
        );
        const body = (await response.json()) as {
          messages: { ID: string; Subject: string }[];
        };
        id =
          body.messages.find((message) =>
            message.Subject.toLowerCase().includes(
              path === "verify-email" ? "verify" : "reset",
            ),
          )?.ID ?? "";
        return id;
      },
      {
        timeout: 15_000,
        message: "Queued identity email should arrive in local Mailpit",
      },
    )
    .not.toBe("");
  const response = await request.get(
    `http://127.0.0.1:8025/api/v1/message/${id}`,
  );
  const body = (await response.json()) as { HTML: string };
  const link = [...body.HTML.matchAll(/href="([^"]+)"/g)]
    .map((match) => match[1]!.replaceAll("&amp;", "&"))
    .find((link) => link.includes(`/${path}?`));
  expect(link).toBeTruthy();
  return link!;
}
// Test-only RFC 6238 interoperability helper; production uses the maintained PHP library.
function totp(secret: string): string {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
  let bits = "";
  for (const letter of secret)
    bits += alphabet.indexOf(letter).toString(2).padStart(5, "0");
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8)
    bytes.push(parseInt(bits.slice(i, i + 8), 2));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const digest = createHmac("sha1", Buffer.from(bytes))
    .update(counter)
    .digest();
  const offset = digest[digest.length - 1]! & 15;
  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(
    6,
    "0",
  );
}
test.describe.serial("identity and administration", () => {
  test.setTimeout(90_000);
  test("cookies, CSRF, public account, organization workflow and sign-out", async ({
    page,
    context,
  }) => {
    await page.goto("/login");
    const rejected = await page.request.post("/api/v1/auth/login", {
      headers: { Origin: "http://127.0.0.1:3100", Accept: "application/json" },
      data: { email: "buyer@browser.example.test", password },
    });
    expect(rejected.status()).toBe(419);
    await page.getByLabel(/^Email address/).fill("buyer@browser.example.test");
    await page.getByLabel(/^Password/).fill(password);
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await expect(
      page.getByRole("heading", { level: 1, name: "Account settings" }),
    ).toBeVisible();
    const cookie = (await context.cookies()).find(
      (cookie) => cookie.name === "propertyradar-browser-session",
    );
    expect(cookie?.httpOnly).toBe(true);
    expect(cookie?.sameSite).toBe("Lax");
    expect(await page.evaluate(() => localStorage.length)).toBe(0);
    await page
      .getByRole("link", { name: "Organizations", exact: true })
      .click();
    await page
      .getByLabel("Organization name", { exact: true })
      .fill(organizationName);
    await page.getByLabel("Organization type").selectOption("brokerage");
    await page.getByRole("button", { name: "Create organization" }).click();
    await expect(
      page.getByRole("heading", {
        level: 1,
        name: organizationName,
      }),
    ).toBeVisible();
    await page
      .getByLabel("Business information for verification (20–1000 characters)")
      .fill(
        "Development fixture organization for browser acceptance tests only.",
      );
    await page
      .getByRole("button", { name: "Submit verification request" })
      .click();
    await expect(
      page.getByText("brokerage · active · pending", { exact: true }),
    ).toBeVisible();
    await page.goto("http://127.0.0.1:3101");
    await expect(
      page
        .getByRole("alert")
        .filter({ hasText: "does not have administration access" }),
    ).toContainText("does not have administration access");
    await page.goto("/account");
    await page.getByRole("button", { name: "Sign out", exact: true }).click();
    await expect(page).toHaveURL("/login");
    expect(
      (
        await page.request.get("/api/v1/account/profile", {
          headers: { Origin: "http://127.0.0.1:3100" },
        })
      ).status(),
    ).toBe(401);
  });
  test("mandatory administrator MFA, server grids, verification and audited reason", async ({
    page,
  }) => {
    await page.goto("http://127.0.0.1:3101/login");
    await page.getByLabel(/^Email address/).fill("owner@browser.example.test");
    await page.getByLabel(/^Password/).fill(password);
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await expect(page).toHaveURL("http://127.0.0.1:3101/security");
    const denied = await page.request.get(
      "http://127.0.0.1:3101/api/v1/admin/users",
      { headers: { Origin: "http://127.0.0.1:3101" } },
    );
    expect(denied.status()).toBe(403);
    await page.getByLabel(/^Current password/).fill(password);
    await page.getByRole("button", { name: "Set up MFA" }).click();
    const secret = await page.locator("code").first().textContent();
    expect(secret).toBeTruthy();
    await page.getByLabel(/^Authentication code/).fill(totp(secret!));
    await page.getByRole("button", { name: "Enable MFA" }).click();
    await expect(
      page.getByText("Save these recovery codes.", { exact: false }),
    ).toBeVisible();
    await page
      .getByRole("button", { name: "Continue to administration" })
      .click();
    await expect(page.getByRole("heading", { name: "Overview", level: 1 })).toBeVisible();
    await page.keyboard.press("Control+k");
    await expect(page.getByRole("dialog", { name: "Quick actions" })).toBeVisible();
    await page.getByLabel("Search quick actions").fill("payment transactions");
    await expect(page.getByRole("dialog").getByText("Payment transactions", {exact:true})).toBeVisible();
    await page.screenshot({ path: "artifacts/phase11b/after-admin-command.png" });
    await page.keyboard.press("Escape");
    await page.getByRole("button", {name:/Quick actions/}).click();
    await page.getByLabel("Search quick actions").fill("add page to favorites");
    await page.keyboard.press("Enter");
    await expect(page.getByText("Favorites", {exact:true})).toBeVisible();
    await page.keyboard.press("Meta+k");
    await page.getByLabel("Search quick actions").fill("dark appearance");
    await page.keyboard.press("Enter");
    await expect(page.getByRole("button", {name:/Quick actions/})).toHaveCSS("color", "rgb(240, 245, 241)");
    await page.screenshot({ path: "artifacts/phase11b/after-admin-dark.png" });
    await page.getByRole("button", {name:/Quick actions/}).click();
    await page.getByLabel("Search quick actions").fill("light appearance");
    await page.keyboard.press("Enter");
    await page.screenshot({ path: "artifacts/phase11/after-desktop-admin-overview.png", fullPage: true });
    for (const [path, title] of [
      ["users", "Users"],
      ["administrators", "Administrators"],
      ["organizations", "Organizations"],
      ["roles", "Roles and permissions"],
      ["account-activity", "Account activity"],
      ["verification-requests", "Verification requests"],
      ["audit-logs", "Audit logs"],
    ]) {
      const response = page.waitForResponse(
        (response) =>
          response.url().includes(`/api/v1/admin/${path}?`) &&
          response.status() === 200,
      );
      await page.goto(`http://127.0.0.1:3101/${path}`);
      const result = await response;
      const body = await result.json();
      expect(body.pagination.per_page).toBe(25);
      await expect(
        page.getByRole("heading", { level: 1, name: title! }),
      ).toBeVisible();
      await expect(page.getByRole("grid")).toBeVisible();
      if (path === "users") await page.screenshot({ path: "artifacts/phase11/after-desktop-admin-users.png", fullPage: true });
    }
    await page.getByRole("button", { name: "Identity and access" }).click();
    await page
      .getByRole("navigation", { name: "Administration navigation" })
      .getByRole("link", { name: "Users", exact: true })
      .click();
    await expect(page.getByRole("grid")).toBeVisible();
    const next = page.waitForResponse(
      (response) =>
        response.url().includes("/admin/users?") &&
        response.url().includes("page=2"),
    );
    await page.getByRole("button", { name: "Go to next page" }).click();
    await next;
    await page.getByLabel(/^Search/).fill("partner@browser.example.test");
    await page.getByRole("button", { name: "Apply filters" }).click();
    await expect(
      page.getByRole("row").filter({ hasText: "partner@browser.example.test" }),
    ).toBeVisible();
    await page
      .getByRole("row")
      .filter({ hasText: "partner@browser.example.test" })
      .getByRole("button", { name: "View", exact: true })
      .click();
    await page.getByRole("button", { name: "Suspend", exact: true }).click();
    await expect(
      page.getByRole("alert").filter({ hasText: "Enter a reason" }),
    ).toContainText("Enter a reason");
    await page
      .getByLabel("Administrative reason")
      .fill("Browser fixture moderation acceptance check");
    await page.getByRole("button", { name: "Suspend", exact: true }).click();
    await expect(page.getByRole("dialog")).not.toBeVisible();
    await expect(
      page.getByRole("row").filter({ hasText: "partner@browser.example.test" }),
    ).toContainText("suspended");
    await page
      .getByRole("navigation", { name: "Administration navigation" })
      .getByRole("link", { name: "Verification requests", exact: true })
      .click();
    await page
      .getByRole("row")
      .filter({ hasText: organizationName })
      .getByRole("button", { name: "View", exact: true })
      .click();
    await page
      .getByLabel("Administrative reason")
      .fill("Browser fixture verification acceptance check");
    await page.getByRole("button", { name: "Approve verification" }).click();
    await expect(page.getByRole("dialog")).not.toBeVisible();
    await expect(
      page.getByRole("row").filter({ hasText: organizationName }),
    ).toContainText("approved");
    await page.getByRole("button", { name: "Security", exact: true }).click();
    await page
      .getByRole("navigation", { name: "Administration navigation" })
      .getByRole("link", { name: "Audit logs", exact: true })
      .click();
    await expect(page.getByRole("grid")).toBeVisible();
    await page.screenshot({
      path: "artifacts/phase02-admin-users.png",
      fullPage: true,
    });
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(
      page.getByRole("button", { name: "Open navigation" }),
    ).toBeVisible();
    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    ).toBe(true);
  });
  test("registration and recovery screens work with first-party cookies", async ({
    page,
  }) => {
    const email = `registration-${Date.now()}@browser.example.test`;
    await page.goto("/register");
    await page
      .getByLabel("Name", { exact: true })
      .fill("Browser registration fixture");
    await page.getByLabel(/^Email address/).fill(email);
    await page.getByLabel(/^Password/).fill(password);
    await page.getByLabel("Confirm password", { exact: true }).fill(password);
    await page
      .getByRole("button", { name: "Create account", exact: true })
      .click();
    await expect(
      page.getByRole("heading", { name: "Verify your email address" }),
    ).toBeVisible();
    await page.screenshot({
      path: "artifacts/phase02-account.png",
      fullPage: true,
    });
    await page.goto(await mailLink(page.request, email, "verify-email"));
    await page
      .getByRole("button", { name: "Verify email address", exact: true })
      .click();
    await expect(page.getByRole("status")).toContainText(
      "Your email address is verified",
    );
    await page.getByRole("link", { name: "Continue to your account" }).click();
    await page.getByRole("button", { name: "Sign out", exact: true }).click();
    await page.goto("/forgot-password");
    await page.getByLabel(/^Email address/).fill(email);
    await page.getByRole("button", { name: "Send reset link" }).click();
    await expect(page.getByRole("status")).toContainText(
      "If the account exists",
    );
    await page.goto(await mailLink(page.request, email, "reset-password"));
    const newPassword = "Browser-recovered-password-456!";
    await page.getByLabel("Password", { exact: true }).fill(newPassword);
    await page
      .getByLabel("Confirm password", { exact: true })
      .fill(newPassword);
    await page
      .getByRole("button", { name: "Choose a new password", exact: true })
      .click();
    await expect(page.getByRole("status")).toContainText("Password reset.");
    await page.getByRole("link", { name: "Sign in", exact: true }).click();
    await expect(page).toHaveURL("/login");
    await expect(
      page.getByRole("heading", { name: "Sign in", exact: true }),
    ).toBeVisible();
    await page.getByLabel("Email address", { exact: true }).fill(email);
    await page.getByLabel("Password", { exact: true }).fill(newPassword);
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await expect(
      page.getByRole("heading", { name: "Account settings", exact: true }),
    ).toBeVisible();
  });
});
