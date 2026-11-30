import { Suspense } from "react"; import { DevelopmentDetails } from "../../../features/condo-radar/discovery";
export const metadata={title:"Development details | CondoRadar"};
export default async function Page({params}:{params:Promise<{"development-slug":string}>}){const {"development-slug":slug}=await params;return <Suspense fallback={<p>Loading development…</p>}><DevelopmentDetails slug={slug}/></Suspense>;}
