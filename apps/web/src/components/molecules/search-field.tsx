import { Input } from "../atoms";
export function SearchField({ defaultValue = "" }: { defaultValue?: string }) {
  return (
    <div className="search-field">
      <label htmlFor="property-search">Location or property name</label>
      <Input
        id="property-search"
        name="q"
        type="search"
        maxLength={120}
        defaultValue={defaultValue}
        placeholder="Search Cebu"
      />
    </div>
  );
}
