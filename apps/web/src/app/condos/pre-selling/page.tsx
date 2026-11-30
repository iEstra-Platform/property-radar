import { Suspense } from "react"; import { CondoDiscovery } from "../../../features/condo-radar/discovery";
export const metadata={title:"Pre-selling condominiums | iestra Condos"}; export default function Page(){return <Suspense fallback={<p>Loading projects…</p>}><CondoDiscovery title="Pre-selling developments" status="pre_selling"/></Suspense>;}
