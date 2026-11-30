import { NextResponse } from "next/server";
const site = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:8080";
export const revalidate = 3600;
export function GET() {
  const segments = ["static", "properties", "developments"];
  const body = `<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${segments.map((segment) => `<sitemap><loc>${site}/sitemaps/${segment}.xml</loc></sitemap>`).join("")}</sitemapindex>`;
  return new NextResponse(body, { headers: { "Content-Type": "application/xml; charset=utf-8", "Cache-Control": "public, s-maxage=3600, stale-while-revalidate=86400" } });
}
