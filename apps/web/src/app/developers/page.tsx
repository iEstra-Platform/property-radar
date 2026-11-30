import { Suspense } from "react"; import { DeveloperDirectory } from "../../features/condo-radar/discovery";
export const metadata={title:"Condominium developers | iestra Condos"};export default function Page(){return <Suspense fallback={<p>Loading developers…</p>}><DeveloperDirectory/></Suspense>;}
