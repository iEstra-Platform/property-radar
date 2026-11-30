import { Suspense } from "react";
import { CondoDiscovery } from "../../features/condo-radar/discovery";
import type { Metadata } from "next";
export async function generateMetadata({searchParams}:{searchParams:Promise<Record<string,string|string[]|undefined>>}):Promise<Metadata>{const filters=await searchParams;const filtered=Object.values(filters).some(value=>value!==undefined);return {title:"Condominium developments | iestra Condos",description:"Explore condominium developments by lifecycle status, published offers, and sourced project information.",alternates:{canonical:"/condos"},...(filtered?{robots:{index:false,follow:true}}:{})};}
export default function Page(){return <Suspense fallback={<p>Loading developments…</p>}><CondoDiscovery title="Condominium developments"/></Suspense>;}
