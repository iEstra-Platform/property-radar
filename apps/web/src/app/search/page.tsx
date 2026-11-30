import Link from "next/link";
import { discoverySchema } from "@propertyradar/validation";
import { DiscoveryTemplate } from "../../components/templates/discovery-template";
export default async function Search({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const result = discoverySchema.safeParse(await searchParams);
  if (!result.success)
    return (
      <section className="discovery-page">
        <h1>Check your search</h1>
        <p>
          Use a search of up to 120 characters and select a valid application.
        </p>
        <Link href="/">Return home</Link>
      </section>
    );
  return (
    <DiscoveryTemplate
      application={result.data.application}
      query={result.data.q}
    />
  );
}
