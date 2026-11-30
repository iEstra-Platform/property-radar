import { Suspense } from "react"; import { CondoComparison } from "../../../features/condo-radar/discovery";
export const metadata={title:"Compare developments | CondoRadar"}; export default function Page(){return <Suspense fallback={<p>Loading comparison…</p>}><CondoComparison/></Suspense>;}
