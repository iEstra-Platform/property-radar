import { Suspense } from "react"; import { CondoDiscovery } from "../../../features/condo-radar/discovery";
export const metadata={title:"Condominiums under construction | iestra Condos"}; export default function Page(){return <Suspense fallback={<p>Loading projects…</p>}><CondoDiscovery title="Under construction" status="under_construction"/></Suspense>;}
