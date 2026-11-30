import { Button, Input, Select } from "../../components/atoms";
export function HomeSearch() {
 return <form action="/search" className="discovery-form home-search" role="search">
   <div><label htmlFor="home-mode">I’m looking to</label><Select id="home-mode" name="mode" defaultValue="buy"><option value="buy">Buy</option><option value="rent">Rent</option><option value="condos">Explore new developments</option><option value="foreclosed">Find foreclosures</option></Select></div>
   <div className="search-field"><label htmlFor="home-query">Property or project name</label><Input id="home-query" name="q" type="search" maxLength={120} placeholder="Enter a name" /></div><Button type="submit">Search</Button>
 </form>;
}
