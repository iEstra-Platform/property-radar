import Link from "next/link";
import { discoverySchema } from "@propertyradar/validation";
import { redirect } from "next/navigation";
export default async function Search({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const params = await searchParams;
  const mode = params.mode;
  if (typeof mode === "string" && ["buy", "rent", "condos", "foreclosed"].includes(mode)) {
    const query = discoverySchema.safeParse({ q: params.q });
    if (query.success) {
      const destination = { buy: "/properties/for-sale", rent: "/properties/for-rent", condos: "/condos", foreclosed: "/properties/foreclosed" }[mode]!;
      const search = new URLSearchParams();
      if (query.data.q) search.set("q", query.data.q);
      redirect(`${destination}${search.size ? `?${search}` : ""}`);
    }
  }
  const result = discoverySchema.safeParse(params);
  if (!result.success || mode !== undefined)
    return (
      <section className="discovery-page">
        <h1>Check your search</h1>
        <p>
          Use a search of up to 120 characters and select a valid application.
        </p>
        <Link href="/">Return home</Link>
      </section>
    );
  const search = new URLSearchParams();
  if (result.data.q) search.set("q", result.data.q);
  const destination = result.data.application === "condo-radar" ? "/condos" : "/properties";
  redirect(`${destination}${search.size ? `?${search}` : ""}`);
}
