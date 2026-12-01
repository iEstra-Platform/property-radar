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
  const [listings, developments] = await Promise.all([
    getPublicData<PublicListing>("/properties?sort=newest&per_page=6", { fresh: true }),
    getPublicData<PublicDevelopment>("/condos?sort=newest&per_page=6", { fresh: true }),
  ]);
  return <HomeTemplate listings={listings} developments={developments} />;
}
