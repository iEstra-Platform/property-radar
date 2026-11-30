import { Suspense } from "react";
import { PropertyComparison } from "../../../features/property-radar/comparison";
export const metadata = { title: "Compare properties | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p>Loading comparison…</p>}>
      <PropertyComparison />
    </Suspense>
  );
}
