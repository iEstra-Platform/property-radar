export class ApiClientError extends Error {
  constructor(
    public readonly status: number,
    public readonly requestId: string | null,
    public readonly code = "request_failed",
    public readonly details: Record<string, string[]> = {},
    message = "The request could not be completed.",
  ) {
    super(message);
  }
}
function cookie(): string | undefined {
  return typeof document === "undefined"
    ? undefined
    : document.cookie
        .split("; ")
        .find((part) => part.startsWith("XSRF-TOKEN="))
        ?.slice("XSRF-TOKEN=".length);
}
export function createApiClient(baseUrl: string) {
  let csrfPending: Promise<void> | null = null;
  async function csrf(signal: AbortSignal): Promise<void> {
    if (!csrfPending)
      csrfPending = fetch(
        `${baseUrl.replace(/\/api\/v1\/?$/, "").replace(/\/$/, "")}/sanctum/csrf-cookie`,
        {
          credentials: "include",
          signal,
          headers: { Accept: "application/json" },
        },
      )
        .then((response) => {
          if (!response.ok)
            throw new ApiClientError(
              response.status,
              response.headers.get("X-Request-ID"),
            );
        })
        .finally(() => {
          csrfPending = null;
        });
    return csrfPending;
  }
  return async function request<T>(
    path: string,
    options: RequestInit = {},
  ): Promise<T> {
    if (!path.startsWith("/") || path.startsWith("//") || path.includes("://"))
      throw new Error("Use a relative API path.");
    const signal = options.signal
      ? AbortSignal.any([options.signal, AbortSignal.timeout(10000)])
      : AbortSignal.timeout(10000);
    const mutation = !["GET", "HEAD", "OPTIONS"].includes(
      (options.method ?? "GET").toUpperCase(),
    );
    if (mutation && typeof document !== "undefined" && !cookie())
      await csrf(signal);
    for (let attempt = 0; attempt < 2; attempt++) {
      const headers = new Headers(options.headers);
      headers.set("Accept", "application/json");
      if (mutation && cookie())
        headers.set("X-XSRF-TOKEN", decodeURIComponent(cookie()!));
      if (
        options.body &&
        !(
          typeof FormData !== "undefined" && options.body instanceof FormData
        ) &&
        !headers.has("Content-Type")
      )
        headers.set("Content-Type", "application/json");
      const response = await fetch(`${baseUrl.replace(/\/$/, "")}${path}`, {
        ...options,
        headers,
        credentials: "include",
        signal,
      });
      if (response.status === 419 && mutation && attempt === 0) {
        await csrf(signal);
        continue;
      }
      if (!response.ok) {
        const body: unknown = await response.json().catch(() => null);
        const safe =
          body && typeof body === "object" && "error" in body
            ? (
                body as {
                  error?: {
                    code?: string;
                    message?: string;
                    details?: Record<string, string[]>;
                  };
                }
              ).error
            : null;
        throw new ApiClientError(
          response.status,
          response.headers.get("X-Request-ID"),
          safe?.code,
          safe?.details,
          safe?.message?.slice(0, 500),
        );
      }
      if (response.status === 204) return undefined as T;
      return response.json() as Promise<T>;
    }
    throw new ApiClientError(
      419,
      null,
      "csrf_expired",
      {},
      "Refresh the page and try again.",
    );
  };
}
export const api = createApiClient("/api/v1");
export function errorMessage(error: unknown): string {
  if (error instanceof ApiClientError) {
    const messages = Object.values(error.details)
      .flat()
      .filter((message): message is string => typeof message === "string");
    return messages.length ? messages.join(" ") : error.message;
  }
  return "The request could not be completed. Please try again.";
}

export function navigateSession(path: string): void {
  const target = new URL(path, window.location.origin);
  if (target.origin !== window.location.origin)
    throw new Error("Use a same-origin destination.");
  window.location.assign(target.href);
}
