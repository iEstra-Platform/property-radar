import { Suspense } from "react";
import { Discovery } from "../../../features/property-radar/discovery";
export const metadata = { title: "Properties for sale | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery
        title="Properties for sale"
        defaults={{ transaction: "sale" }}
      />
    </Suspense>
  );
}
