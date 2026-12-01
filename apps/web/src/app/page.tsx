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
  const [listings, developments, locations] = await Promise.all([
    getPublicData<PublicListing>("/properties?market=cebu&sort=newest&per_page=6", { fresh: true }),
    getPublicData<PublicDevelopment>("/condos?market=cebu&sort=newest&per_page=6", { fresh: true }),
    getPublicData<{id:string;name:string}>("/catalog/home-locations"),
  ]);
  return <HomeTemplate listings={listings} developments={developments} locations={locations.data} />;
}
