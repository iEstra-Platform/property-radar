export type PublicPage<T> = { data: T[]; pagination?: { next_cursor?: string | null }; unavailable?: boolean };
export type PublicListing = { id: string; slug: string; title: string; asking_price_minor: number | null; transaction_type: string; property_type: string; city: string; barangay?: string | null; source?: string; last_checked_at: string | null; thumbnail_url?: string | null; foreclosed?: boolean };
export type PublicDevelopment = { id: string; slug: string; name: string; developer: string; city: string | null; status: string; last_verified_at: string | null; min_verified_price_minor: number | null; thumbnail_id?: string | null };

const apiOrigin = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8080").replace(/\/$/, "");
const apiPath = (path: string) => `${apiOrigin}/api/v1${path}`;

export async function getPublicData<T>(path: string): Promise<PublicPage<T>> {
  try {
    const response = await fetch(apiPath(path), { headers: { Accept: "application/json" }, next: { revalidate: 300 } });
    if (!response.ok) return { data: [], unavailable: true };
    const result = (await response.json()) as { data?: T[]; pagination?: { next_cursor?: string | null } };
    return { data: Array.isArray(result.data) ? result.data : [], pagination: result.pagination };
  } catch {
    return { data: [], unavailable: true };
  }
}

export async function getPublicRecord<T>(path: string): Promise<T | null> {
  try {
    const response = await fetch(apiPath(path), { headers: { Accept: "application/json" }, next: { revalidate: 300 } });
    if (!response.ok) return null;
    const result = (await response.json()) as { data?: T };
    return result.data ?? null;
  } catch {
    return null;
  }
}

export const siteUrl = (path: string) => new URL(path, process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:8080").toString();
