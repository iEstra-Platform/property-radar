export type PublicPage<T> = { data: T[]; pagination?: { next_cursor?: string | null }; unavailable?: boolean };
export type PublicListing = { id: string; slug: string; title: string; asking_price_minor: number | null; transaction_type: string; rental_period?: string | null; property_type: string; city: string; barangay?: string | null; source?: string; last_checked_at: string | null; thumbnail_url?: string | null; thumbnail_alt?: string | null; lot_area: string | null; floor_area: string | null; bedrooms: number | null };
export type PublicDevelopment = { id: string; slug: string; name: string; developer: string; city: string | null; address?: string | null; status: string; status_source?: string | null; last_verified_at: string | null; min_verified_price_minor: number | null; max_verified_price_minor: number | null; available_unit_type_count?: number | null; turnover_summary?: string | null; target_turnover_at?: string | null; thumbnail_id?: string | null; thumbnail_alt?: string | null; thumbnail_provenance?: string | null };

const apiOrigin = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8080").replace(/\/$/, "");
const apiPath = (path: string) => `${apiOrigin}/api/v1${path}`;

export async function getPublicData<T>(path: string, options: { fresh?: boolean } = {}): Promise<PublicPage<T>> {
  try {
    const response = await fetch(apiPath(path), { headers: { Accept: "application/json" }, ...(options.fresh ? { cache: "no-store" as const } : { next: { revalidate: 300 } }) });
    if (!response.ok) return { data: [], unavailable: true };
    const result = (await response.json()) as { data?: T[]; pagination?: { next_cursor?: string | null } };
    if (!Array.isArray(result.data)) return { data: [], unavailable: true };
    return { data: result.data, pagination: result.pagination };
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
