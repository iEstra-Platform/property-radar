import { HomeTemplate } from "../components/templates/home-template";
import { getPublicData, type PublicDevelopment, type PublicListing } from "../services/public-data";
import type { Metadata } from "next";

export const metadata: Metadata = {
  title: "Properties and condominium developments",
  description: "Explore verified property listings and sourced condominium development information in the Philippines, starting with Cebu.",
  alternates: { canonical: "/" },
  openGraph: { title: "iestra", description: "Property listings and condominium development information, starting with Cebu.", url: "/", type: "website" },
};

export default async function Home() {
  const [listings, foreclosures, developments, locations] = await Promise.all([
    getPublicData<PublicListing>("/properties?per_page=6"),
    getPublicData<PublicListing>("/properties?foreclosed=1&per_page=4"),
    getPublicData<PublicDevelopment>("/condos?per_page=6"),
    getPublicData<{id:string;name:string}>("/catalog/home-locations"),
  ]);
  return <HomeTemplate listings={listings.data} foreclosures={foreclosures.data} developments={developments.data.filter((item) => item.last_verified_at)} locations={locations.data} unavailable={Boolean(listings.unavailable || foreclosures.unavailable || developments.unavailable)} />;
}
