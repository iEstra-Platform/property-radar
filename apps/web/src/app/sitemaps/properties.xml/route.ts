import { NextResponse } from "next/server";
import { getPublicData, type PublicListing, siteUrl } from "../../../services/public-data";
export const revalidate = 3600;
const xml = (value: string) => value.replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;").replaceAll('"', "&quot;").replaceAll("'", "&apos;");
export async function GET() {
  const result = await getPublicData<PublicListing>("/properties?per_page=50");
  const urls = result.data.map((item) => `<url><loc>${xml(siteUrl(`/properties/${encodeURIComponent(item.slug)}`))}</loc>${item.last_checked_at ? `<lastmod>${xml(new Date(item.last_checked_at).toISOString())}</lastmod>` : ""}</url>`).join("");
  return new NextResponse(`<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${urls}</urlset>`, { headers: { "Content-Type": "application/xml; charset=utf-8", "Cache-Control": "public, s-maxage=3600, stale-while-revalidate=86400" } });
}
