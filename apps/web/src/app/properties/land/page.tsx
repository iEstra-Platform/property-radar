import { Suspense } from "react";
import { Discovery } from "../../../features/property-radar/discovery";
export const metadata = { title: "Land | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery title="Land" defaults={{ category: "land" }} />
    </Suspense>
  );
}
