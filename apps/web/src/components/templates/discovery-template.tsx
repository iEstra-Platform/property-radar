import { Breadcrumb } from "../molecules/breadcrumb";
import { EmptyState } from "../molecules/states";
import { DiscoveryForm } from "../../features/search/discovery-form";
export function DiscoveryTemplate({
  application,
  query = "",
}: {
  application: "property-radar" | "condo-radar";
  query?: string;
}) {
  const title =
    application === "property-radar" ? "Browse properties" : "New developments";
  return (
    <section className="discovery-page">
      <Breadcrumb items={[{ label: "Home", href: "/" }, { label: title }]} />
      <p className="eyebrow">
        {application === "property-radar" ? "IESTRA PROPERTIES" : "IESTRA CONDOS"}
      </p>
      <h1>{title}</h1>
      <DiscoveryForm application={application} query={query} />
      <EmptyState
        title={
          query
            ? `No published results for “${query}”`
            : "Coverage is being prepared"
        }
      >
        Authorized listings have not been published yet. Try another search or
        return as coverage becomes available.
      </EmptyState>
    </section>
  );
}
