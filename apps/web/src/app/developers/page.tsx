import { Suspense } from "react"; import { DeveloperDirectory } from "../../features/condo-radar/discovery";
export const metadata={title:"Condominium developers | CondoRadar"};export default function Page(){return <Suspense fallback={<p>Loading developers…</p>}><DeveloperDirectory/></Suspense>;}
