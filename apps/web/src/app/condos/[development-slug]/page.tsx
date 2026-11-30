import { Suspense } from "react"; import { DevelopmentDetails } from "../../../features/condo-radar/discovery";
import type { Metadata } from "next";
import { getPublicRecord, siteUrl } from "../../../services/public-data";
type DevelopmentMetadata = { name: string; slug: string; developer: string; city: string | null; description?: string | null; last_verified_at?: string | null };
export async function generateMetadata({params}:{params:Promise<{"development-slug":string}>}):Promise<Metadata>{
  const {"development-slug":slug}=await params;
  const development=await getPublicRecord<DevelopmentMetadata>(`/condos/${encodeURIComponent(slug)}`);
  if(!development)return {title:"Development unavailable | iestra Condos",robots:{index:false,follow:true}};
  const description=development.description?.slice(0,300)||`${development.name} by ${development.developer}${development.city?` in ${development.city}`:""}. View project details and source information on iestra Condos.`;
  return {title:`${development.name} | iestra Condos`,description,alternates:{canonical:`/condos/${encodeURIComponent(development.slug)}`},openGraph:{title:`${development.name} | iestra Condos`,description,url:siteUrl(`/condos/${encodeURIComponent(development.slug)}`),type:"article"}};
}
export default async function Page({params}:{params:Promise<{"development-slug":string}>}){const {"development-slug":slug}=await params;return <Suspense fallback={<p>Loading development…</p>}><DevelopmentDetails slug={slug}/></Suspense>;}
