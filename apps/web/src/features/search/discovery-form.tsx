import { Button, Select } from "../../components/atoms";
import { SearchField } from "../../components/molecules/search-field";
export function DiscoveryForm({
  application = "property-radar",
  query = "",
}: {
  application?: "property-radar" | "condo-radar";
  query?: string;
}) {
  return (
    <form action="/search" className="discovery-form" role="search">
      <SearchField defaultValue={query} />
      <div>
        <label htmlFor="application">Explore</label>
        <Select id="application" name="application" defaultValue={application}>
          <option value="property-radar">Properties</option>
          <option value="condo-radar">Condominium developments</option>
        </Select>
      </div>
      <Button type="submit">Search</Button>
    </form>
  );
}
