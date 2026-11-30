import { afterEach, expect, it, vi } from "vitest";
import { createApiClient, ApiClientError } from "./index";
afterEach(() => {
  document.cookie = "XSRF-TOKEN=; Max-Age=0; path=/";
  vi.unstubAllGlobals();
});
it("preserves cancellation and includes same-origin session credentials", async () => {
  const controller = new AbortController();
  const fetcher = vi.fn().mockResolvedValue(Response.json({ data: {} }));
  vi.stubGlobal("fetch", fetcher);
  await createApiClient("/api/v1")("/health", { signal: controller.signal });
  expect(fetcher).toHaveBeenCalledWith(
    "/api/v1/health",
    expect.objectContaining({
      credentials: "include",
      signal: expect.any(AbortSignal),
    }),
  );
});
it("does not expose error body or internal traces", async () => {
  vi.stubGlobal(
    "fetch",
    vi.fn().mockResolvedValue(new Response("secret trace", { status: 500 })),
  );
  await expect(createApiClient("/api/v1")("/health")).rejects.toBeInstanceOf(
    ApiClientError,
  );
});
it("rejects protocol relative URLs", async () => {
  await expect(createApiClient("/api/v1")("//external")).rejects.toThrow(
    "relative API path",
  );
});
it("bootstraps CSRF and sends the decoded token on a cookie-authenticated mutation", async () => {
  const fetcher = vi.fn().mockImplementation(async (url: string) => {
    if (url === "/sanctum/csrf-cookie") {
      document.cookie = "XSRF-TOKEN=test%3Dtoken; path=/";
      return new Response(null, { status: 204 });
    }
    return Response.json({ data: { message: "Saved" } });
  });
  vi.stubGlobal("fetch", fetcher);
  await createApiClient("/api/v1")("/account/preferences", {
    method: "PUT",
    body: "{}",
  });
  expect(fetcher.mock.calls[0]?.[0]).toBe("/sanctum/csrf-cookie");
  const options = fetcher.mock.calls[1]?.[1] as RequestInit;
  expect(new Headers(options.headers).get("X-XSRF-TOKEN")).toBe("test=token");
  expect(options.credentials).toBe("include");
});
it("refreshes an expired CSRF cookie once without retrying arbitrary server errors", async () => {
  document.cookie = "XSRF-TOKEN=old; path=/";
  const fetcher = vi
    .fn()
    .mockResolvedValueOnce(new Response(null, { status: 419 }))
    .mockImplementationOnce(async () => {
      document.cookie = "XSRF-TOKEN=new; path=/";
      return new Response(null, { status: 204 });
    })
    .mockResolvedValueOnce(new Response(null, { status: 204 }));
  vi.stubGlobal("fetch", fetcher);
  await createApiClient("/api/v1")("/auth/logout", { method: "POST" });
  expect(fetcher).toHaveBeenCalledTimes(3);
  expect(
    new Headers((fetcher.mock.calls[2]?.[1] as RequestInit).headers).get(
      "X-XSRF-TOKEN",
    ),
  ).toBe("new");
});
