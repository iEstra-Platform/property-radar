import { describe, expect, it, vi } from "vitest";
import { renderToStaticMarkup } from "react-dom/server";
import { HomeTemplate } from "./home-template";
import type { PublicDevelopment, PublicListing } from "../../services/public-data";
vi.mock("../../features/search/home-search", () => ({ HomeSearch: () => null }));
const property: PublicListing = { id: "listing-id", slug: "fixture-property", title: "Fixture property", asking_price_minor: null, transaction_type: "rent", property_type: "House and lot", city: "Liloan", last_checked_at: null, lot_area: null, floor_area: null, bedrooms: null };
const development: PublicDevelopment = { id: "development-id", slug: "fixture-development", name: "Fixture development", developer: "Fixture developer", city: "Liloan", status: "pre_selling", last_verified_at: null, min_verified_price_minor: null, max_verified_price_minor: null };
function markup(properties: PublicListing[], condos: PublicDevelopment[], propertyError = false, condoError = false) { return renderToStaticMarkup(<HomeTemplate listings={{data: properties, unavailable: propertyError}} developments={{data: condos, unavailable: condoError}}/>); }
describe("homepage inventory", () => {
  it("renders distinct bounded cards with specific detail links and honest fallbacks", () => {
    const html = markup(Array.from({length: 7}, (_, i) => ({...property, id: `listing-${i}`})), Array.from({length: 7}, (_, i) => ({...development, id: `development-${i}`})));
    expect(html.match(/class="property-card"/g)).toHaveLength(6);
    expect(html.match(/class="condo-card"/g)).toHaveLength(6);
    expect(html).toContain('/properties/fixture-property?listing=listing-0');
    expect(html).toContain('/condos/fixture-development');
    expect(html).toContain('Image unavailable');
    expect(html).toContain('Project image unavailable');
    expect(html).toContain('Price not disclosed');
    expect(html).not.toContain('listed rental period');
  });
  it("keeps empty and failed collections independent", () => {
    expect(markup([property], [])).toContain('No published condo developments');
    expect(markup([], [development])).toContain('No published properties');
    const empty = markup([], []);
    expect(empty).toContain('No published condo developments');
    expect(empty).toContain('No published properties');
    const failed = markup([], [development], true);
    expect(failed).toContain('Properties are temporarily unavailable');
    expect(failed).not.toContain('No published properties');
    expect(failed).toContain('Fixture development');
    expect(markup([property], [], false, true)).toContain('Condo developments are temporarily unavailable');
  });
});
