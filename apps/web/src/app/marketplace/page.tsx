import type { Metadata } from "next";
import { ServiceDirectory } from "../../features/marketplace/service-directory";
export const metadata: Metadata = { title: "Property services | iestra", description: "Browse reviewed property service provider profiles and their listed service areas.", alternates: { canonical: "/marketplace" } };
export default function Page() { return <ServiceDirectory />; }
