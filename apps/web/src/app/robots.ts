import type { MetadataRoute } from "next";
export default function robots(): MetadataRoute.Robots {
  const site = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:8080";
  return { rules: [{ userAgent: "*", allow: "/", disallow: ["/search", "/account/", "/login", "/register", "/forgot-password", "/reset-password", "/mfa"] }], sitemap: `${site}/sitemap.xml`, host: site };
}
