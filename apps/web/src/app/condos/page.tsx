import { Suspense } from "react";
import { CondoDiscovery } from "../../features/condo-radar/discovery";
export const metadata={title:"Condominium developments | CondoRadar"};
export default function Page(){return <Suspense fallback={<p>Loading developments…</p>}><CondoDiscovery title="Condominium developments"/></Suspense>;}
