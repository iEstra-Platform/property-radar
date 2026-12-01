import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { renderToStaticMarkup } from "react-dom/server";
import { HomeTemplate } from "./home-template";
import type { PublicDevelopment, PublicListing } from "../../services/public-data";

vi.mock("../../features/search/home-search", () => ({ HomeSearch: ({ selectedCity }: { selectedCity: string }) => <output aria-label="Search city">{selectedCity}</output> }));
const property: PublicListing = { id: "listing-id", slug: "fixture-property", title: "Fixture property", asking_price_minor: null, transaction_type: "rent", property_type: "House and lot", city: "Liloan", last_checked_at: null, lot_area: null, floor_area: null, bedrooms: null };
const development: PublicDevelopment = { id: "development-id", slug: "fixture-development", name: "Fixture development", developer: "Fixture developer", city: "Liloan", status: "pre_selling", last_verified_at: null, min_verified_price_minor: null, max_verified_price_minor: null };
const cityId = "01m8pxtbp287w0a0yxggkjxkh8";
const props = (properties: PublicListing[], condos: PublicDevelopment[], propertyError = false, condoError = false) => ({ listings: {data: properties, unavailable: propertyError}, developments: {data: condos, unavailable: condoError} });

beforeEach(() => localStorage.clear());
afterEach(() => vi.unstubAllGlobals());

describe("homepage inventory", () => {
  it("renders a stable loading state on the server until device preference is restored", () => {
    const html = renderToStaticMarkup(<HomeTemplate {...props([property], [development])}/>);
    expect(html).toContain("Loading properties");
    expect(html).toContain("Loading condo developments");
    expect(html).not.toContain("Fixture property");
    expect(html).not.toContain("Fixture development");
  });

  it("renders distinct bounded cards with specific detail links and honest fallbacks after restoration", async () => {
    const {container} = render(<HomeTemplate {...props(Array.from({length: 7}, (_, i) => ({...property, id: `listing-${i}`})), Array.from({length: 7}, (_, i) => ({...development, id: `development-${i}`})))}/>);
    await screen.findAllByText("Fixture development");
    expect(container.querySelectorAll(".property-card")).toHaveLength(6);
    expect(container.querySelectorAll(".condo-card")).toHaveLength(6);
    expect(container.innerHTML).toContain('/properties/fixture-property?listing=listing-0');
    expect(container.innerHTML).toContain('/condos/fixture-development');
    expect(screen.getAllByText("Image unavailable")).toHaveLength(6);
    expect(screen.getAllByText("Project image unavailable")).toHaveLength(6);
    expect(screen.getAllByText("Price not disclosed")).toHaveLength(6);
    expect(container.innerHTML).not.toContain("listed rental period");
  });

  it("keeps empty and failed collections independent after restoration", async () => {
    const {rerender} = render(<HomeTemplate {...props([property], [])}/>);
    expect(await screen.findByText(/No published condo developments/)).toBeInTheDocument();
    rerender(<HomeTemplate {...props([], [development])}/>);
    expect(screen.getByText(/No published properties/)).toBeInTheDocument();
    rerender(<HomeTemplate {...props([], [])}/>);
    expect(screen.getByText(/No published condo developments/)).toBeInTheDocument();
    expect(screen.getByText(/No published properties/)).toBeInTheDocument();
    rerender(<HomeTemplate {...props([], [development], true)}/>);
    expect(screen.getByText("Properties are temporarily unavailable. Please try again later.")).toBeInTheDocument();
    expect(screen.queryByText(/No published properties/)).not.toBeInTheDocument();
    expect(screen.getByText("Fixture development")).toBeInTheDocument();
    rerender(<HomeTemplate {...props([property], [], false, true)}/>);
    expect(screen.getByText("Condo developments are temporarily unavailable. Please try again later.")).toBeInTheDocument();
  });

  it("does not send coordinates when a location callback arrives after unmount", async () => {
    let success!: PositionCallback;
    const location = { getCurrentPosition: vi.fn((callback: PositionCallback) => { success = callback; }) };
    vi.stubGlobal("navigator", {geolocation: location});
    const fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);
    const view = render(<HomeTemplate {...props([], [])}/>);
    fireEvent.click(screen.getByRole("button", {name: "Use my location"}));
    expect(location.getCurrentPosition).toHaveBeenCalledOnce();
    view.unmount();
    await act(async () => success({coords: {latitude: 10.3, longitude: 123.9, accuracy: 50}} as GeolocationPosition));
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("restores a city and keeps each collection loading until its own response arrives", async () => {
    localStorage.setItem("iestra.home.city", cityId);
    let resolveProperties!: (response: Response) => void;
    let resolveCondos!: (response: Response) => void;
    const propertyRequest = new Promise<Response>(resolve => { resolveProperties = resolve; });
    const condoRequest = new Promise<Response>(resolve => { resolveCondos = resolve; });
    const fetchMock = vi.fn((url: string | URL | Request) => {
      const path = String(url);
      if (path.includes("/catalog/lookups/locations?id=")) return Promise.resolve(Response.json({data: [{id: cityId, name: "Liloan", level: "city"}]}));
      if (path.includes("/properties?")) return propertyRequest;
      if (path.includes("/condos?")) return condoRequest;
      throw new Error(`Unexpected request: ${path}`);
    });
    vi.stubGlobal("fetch", fetchMock);
    render(<HomeTemplate {...props([property], [development])}/>);
    const properties = await screen.findByRole("region", {name: "Properties in Liloan"});
    const condos = screen.getByRole("region", {name: "Condo developments in Liloan"});
    expect(within(properties).getByText("Loading properties…")).toBeInTheDocument();
    expect(within(condos).getByText("Loading condo developments…")).toBeInTheDocument();
    expect(screen.getByLabelText("Search city")).toHaveTextContent(cityId);
    expect(within(properties).getByRole("link", {name: "Browse properties"})).toHaveAttribute("href", `/properties?location=${cityId}`);
    expect(within(condos).getByRole("link", {name: "Browse condo developments"})).toHaveAttribute("href", `/condos?city=${cityId}`);
    await act(async () => resolveProperties(Response.json({data: [property]})));
    expect(await within(properties).findByText("Fixture property")).toBeInTheDocument();
    expect(within(condos).getByText("Loading condo developments…")).toBeInTheDocument();
    await act(async () => resolveCondos(Response.json({data: []})));
    expect(await within(condos).findByText(/No published condo developments/)).toHaveTextContent("Liloan");
    expect(fetchMock.mock.calls.map(call => String(call[0]))).toContain(`/api/v1/properties?location=${cityId}&sort=newest&per_page=6`);
  });

  it("manual selection overrides the remembered city and rejects late feed responses", async () => {
    const secondCity = "01m8pxtbp287w0a0yxggkjxkh9";
    localStorage.setItem("iestra.home.city", cityId);
    let releaseOld!: (response: Response) => void;
    let oldSignal: AbortSignal | null | undefined;
    const oldRequest = new Promise<Response>(resolve => { releaseOld = resolve; });
    const fetchMock = vi.fn((url: string | URL | Request, options?: RequestInit) => {
      const path = String(url);
      if (path.includes("/catalog/lookups/locations?id=")) {
        const id = new URL(path, "http://localhost").searchParams.get("id");
        return Promise.resolve(Response.json({data: [{id, name: id === cityId ? "Liloan" : "Mandaue City", level: "city"}]}));
      }
      if (path.includes("/catalog/lookups/locations?q=")) return Promise.resolve(Response.json({data: [{id: cityId, name: "Liloan", level: "city"}, {id: secondCity, name: "Mandaue City", level: "city"}], pagination: {next_cursor: null}}));
      if (path.includes(`/properties?location=${cityId}`)) { oldSignal = options?.signal; return oldRequest; }
      if (path.includes(`/properties?location=${secondCity}`)) return Promise.resolve(Response.json({data: [{...property, id: "new-listing", title: "Mandaue listing", city: "Mandaue City"}]}));
      if (path.includes("/condos?city=")) return Promise.resolve(Response.json({data: []}));
      throw new Error(`Unexpected request: ${path}`);
    });
    vi.stubGlobal("fetch", fetchMock);
    render(<HomeTemplate {...props([property], [development])}/>);
    await screen.findByRole("heading", {name: "Properties in Liloan"});
    await waitFor(() => expect(oldSignal).toBeDefined());
    fireEvent.click(screen.getByRole("button", {name: "Change location"}));
    const picker = screen.getByRole("region", {name: "Location"});
    await within(picker).findByRole("option", {name: /Mandaue City/});
    fireEvent.change(within(picker).getByRole("textbox", {name: "Find a location"}), {target: {value: "Mandaue"}});
    expect(localStorage.getItem("iestra.home.city")).toBe(cityId);
    expect(screen.getByRole("heading", {name: "Properties in Liloan"})).toBeInTheDocument();
    fireEvent.change(within(picker).getByRole("combobox", {name: "Location"}), {target: {value: secondCity}});
    expect(await screen.findByRole("heading", {name: "Properties in Mandaue City"})).toBeInTheDocument();
    expect(await screen.findByText("Mandaue listing")).toBeInTheDocument();
    expect(localStorage.getItem("iestra.home.city")).toBe(secondCity);
    expect(oldSignal?.aborted).toBe(true);
    await act(async () => releaseOld(Response.json({data: [{...property, title: "Old city listing"}]})));
    expect(screen.queryByText("Old city listing")).not.toBeInTheDocument();
    expect(screen.getByText("Mandaue listing")).toBeInTheDocument();
  });

  it("keeps geolocation failure as a recoverable manual-selection state", async () => {
    const getCurrentPosition = vi.fn((_success: PositionCallback, failure: PositionErrorCallback) => failure({ code: 1, message: "denied" } as GeolocationPositionError));
    vi.stubGlobal("navigator", {geolocation: {getCurrentPosition}});
    render(<HomeTemplate {...props([], [])}/>);
    fireEvent.click(screen.getByRole("button", {name: "Use my location"}));
    expect(await screen.findByText("Location permission was denied or timed out. Choose a city to browse.")).toHaveAttribute("role", "status");
    expect(screen.getByRole("button", {name: "Choose location"})).toBeEnabled();
  });

  it("does not use a city preference as a shared response cache across city feeds", async () => {
    localStorage.setItem("iestra.home.city", cityId);
    const secondCity = "01m8pxtbp287w0a0yxggkjxkh9";
    const requests: string[] = [];
    const fetchMock = vi.fn((url: string | URL | Request) => {
      const path = String(url);
      requests.push(path);
      const parsed = new URL(path, "http://localhost");
      if (parsed.pathname.endsWith("/catalog/lookups/locations")) {
        const id = parsed.searchParams.get("id");
        const q = parsed.searchParams.get("q");
        const data = id
          ? [{id, name: id === cityId ? "Liloan" : "Mandaue City", level: "city"}]
          : q ? [{id: secondCity, name: "Mandaue City", level: "city", parent_name: "Fixture Province"}] : [];
        return Promise.resolve(Response.json({data, pagination: {next_cursor: null}}));
      }
      if (parsed.pathname.endsWith("/properties")) {
        const id = parsed.searchParams.get("location");
        return Promise.resolve(Response.json({data: [{...property, id: `property-${id}`, title: `Property ${id}`}]}));
      }
      if (parsed.pathname.endsWith("/condos")) {
        const id = parsed.searchParams.get("city");
        return Promise.resolve(Response.json({data: [{...development, id: `condo-${id}`, name: `Condo ${id}`}]}));
      }
      throw new Error(`Unexpected request: ${path}`);
    });
    vi.stubGlobal("fetch", fetchMock);
    render(<HomeTemplate {...props([], [])}/>);
    expect(await screen.findByText(`Property ${cityId}`)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", {name: "Change location"}));
    const picker = screen.getByRole("region", {name: "Location"});
    fireEvent.change(within(picker).getByRole("textbox", {name: "Find a location"}), {target: {value: "Mandaue"}});
    await waitFor(() => expect(requests.some(path => path.includes("locations?q=Mandaue"))).toBe(true));
    fireEvent.change(within(picker).getByRole("combobox", {name: "Location"}), {target: {value: secondCity}});
    expect(await screen.findByText(`Property ${secondCity}`)).toBeInTheDocument();
    expect(screen.getByText(`Condo ${secondCity}`)).toBeInTheDocument();
    expect(requests.some(path => path.includes(`properties?location=${secondCity}`))).toBe(true);
    expect(requests.some(path => path.includes(`condos?city=${secondCity}`))).toBe(true);
    expect(localStorage.getItem("iestra.home.city")).toBe(secondCity);
  });
});
