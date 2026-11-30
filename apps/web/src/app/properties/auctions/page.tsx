import { Suspense } from "react";
import { Discovery } from "../../../features/property-radar/discovery";
export const metadata = { title: "Property auctions | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery
        title="Property auctions"
        defaults={{ transaction: "auction" }}
      />
    </Suspense>
  );
}
