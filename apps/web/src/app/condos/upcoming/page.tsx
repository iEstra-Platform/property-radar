import { Suspense } from "react"; import { CondoDiscovery } from "../../../features/condo-radar/discovery";
export const metadata={title:"Upcoming condominiums | iestra Condos"}; export default function Page(){return <Suspense fallback={<p>Loading projects…</p>}><CondoDiscovery title="Upcoming developments" status="upcoming"/></Suspense>;}
