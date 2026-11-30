import { Suspense } from "react";
import { PropertyDetails } from "../../../features/property-radar/property-details";
import type { Metadata } from "next";
import { getPublicRecord, siteUrl } from "../../../services/public-data";
type ListingMetadata = { title: string; description?: string | null; slug: string };
export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }): Promise<Metadata> {
  const { slug } = await params;
  const listing = await getPublicRecord<ListingMetadata>(`/properties/${encodeURIComponent(slug)}`);
  if (!listing) return { title: "Property unavailable | PropertyRadar PH", robots: { index: false, follow: true } };
  const description = listing.description?.slice(0, 300) || `${listing.title}. Check listing details, source information, and last checked date on PropertyRadar PH.`;
  return { title: listing.title, description, alternates: { canonical: `/properties/${encodeURIComponent(listing.slug)}` }, openGraph: { title: listing.title, description, url: siteUrl(`/properties/${encodeURIComponent(listing.slug)}`), type: "article" } };
}
export default async function Page({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  return (
    <Suspense fallback={<p>Loading property…</p>}>
      <PropertyDetails slug={slug} />
    </Suspense>
  );
}
