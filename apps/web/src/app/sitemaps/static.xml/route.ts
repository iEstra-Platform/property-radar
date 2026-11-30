import { NextResponse } from "next/server";
const site = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:8080";
const pages = ["/", "/properties", "/properties/for-sale", "/properties/for-rent", "/properties/foreclosed", "/properties/auctions", "/properties/land", "/properties/commercial", "/condos", "/condos/upcoming", "/condos/pre-selling", "/condos/ready-for-occupancy", "/condos/turnover", "/developers", "/marketplace", "/intelligence/market", "/intelligence/calculators", "/pricing"];
export const revalidate = 3600;
export function GET() {
  const body = `<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${pages.map((path) => `<url><loc>${site}${path}</loc></url>`).join("")}</urlset>`;
  return new NextResponse(body, { headers: { "Content-Type": "application/xml; charset=utf-8", "Cache-Control": "public, s-maxage=3600, stale-while-revalidate=86400" } });
}
