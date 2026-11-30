import { Suspense } from "react";
import { Discovery } from "../../features/property-radar/discovery";
import type { Metadata } from "next";
export async function generateMetadata({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }): Promise<Metadata> {
  const filters = await searchParams;
  const filtered = Object.values(filters).some((value) => value !== undefined);
  return { title: "Browse properties | PropertyRadar PH", description: "Browse currently published property listings with source and verification details.", alternates: { canonical: "/properties" }, ...(filtered ? { robots: { index: false, follow: true } } : {}) };
}
export default function Page() {
  return (
    <Suspense fallback={<p role="status">Loading properties…</p>}>
      <Discovery title="Browse properties" defaults={{}} />
    </Suspense>
  );
}
