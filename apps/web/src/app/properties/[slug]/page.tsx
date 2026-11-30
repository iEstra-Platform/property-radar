import { Suspense } from "react";
import { PropertyDetails } from "../../../features/property-radar/property-details";
export const metadata = { title: "Property details | PropertyRadar PH" };
export default async function Page({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  return (
    <Suspense fallback={<p>Loading property…</p>}>
      <PropertyDetails slug={slug} />
    </Suspense>
  );
}
