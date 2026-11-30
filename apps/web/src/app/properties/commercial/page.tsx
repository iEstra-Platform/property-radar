import { Suspense } from "react";
import { Discovery } from "../../../features/property-radar/discovery";
export const metadata = { title: "Commercial properties | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery
        title="Commercial properties"
        defaults={{ category: "commercial" }}
      />
    </Suspense>
  );
}
