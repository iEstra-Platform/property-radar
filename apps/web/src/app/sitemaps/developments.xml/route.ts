import { NextResponse } from "next/server";
import { getPublicData, type PublicDevelopment, siteUrl } from "../../../services/public-data";
export const revalidate = 3600;
const xml = (value: string) => value.replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;").replaceAll('"', "&quot;").replaceAll("'", "&apos;");
export async function GET() {
  const result = await getPublicData<PublicDevelopment>("/condos?per_page=50");
  const urls = result.data.filter((item) => item.last_verified_at).map((item) => `<url><loc>${xml(siteUrl(`/condos/${encodeURIComponent(item.slug)}`))}</loc>${item.last_verified_at ? `<lastmod>${xml(new Date(item.last_verified_at).toISOString())}</lastmod>` : ""}</url>`).join("");
  return new NextResponse(`<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${urls}</urlset>`, { headers: { "Content-Type": "application/xml; charset=utf-8", "Cache-Control": "public, s-maxage=3600, stale-while-revalidate=86400" } });
}
