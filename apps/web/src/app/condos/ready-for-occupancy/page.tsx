import { Suspense } from "react"; import { CondoDiscovery } from "../../../features/condo-radar/discovery";
export const metadata={title:"Ready for occupancy condominiums | iestra Condos"}; export default function Page(){return <Suspense fallback={<p>Loading projects…</p>}><CondoDiscovery title="Ready for occupancy" status="ready_for_occupancy"/></Suspense>;}
