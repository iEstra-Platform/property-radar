import { Suspense } from "react";
import { Discovery } from "../../../features/property-radar/discovery";
export const metadata = { title: "Foreclosed properties | PropertyRadar PH" };
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery title="Foreclosed properties" defaults={{ foreclosed: "1" }} />
    </Suspense>
  );
}
