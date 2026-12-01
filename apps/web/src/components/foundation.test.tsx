import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { DiscoveryForm } from "../features/search/discovery-form";
import { ErrorState } from "./molecules/states";
import { PropertyCard } from "./organisms/property-card";
import { Dialog } from "./molecules/dialog";
import { DevelopmentCard } from "../features/condo-radar/development-card";
describe("public foundations", () => {
  it("provides an accessible GET search with bounded input", () => {
    render(<DiscoveryForm />);
    expect(screen.getByRole("search")).toHaveAttribute("action", "/search");
    expect(screen.getByLabelText("Location or property name")).toHaveAttribute(
      "maxlength",
      "120",
    );
    expect(screen.getByLabelText("Explore")).toHaveValue("property-radar");
  });
  it("retries errors", async () => {
    const retry = vi.fn();
    render(<ErrorState retry={retry} />);
    await userEvent.click(screen.getByRole("button"));
    expect(retry).toHaveBeenCalledOnce();
  });
  it("opens and dismisses a labeled dialog", async () => {
    render(
      <Dialog
        title="Details"
        description="Property source"
        trigger={<button>Open</button>}
      >
        Content
      </Dialog>,
    );
    await userEvent.click(screen.getByText("Open"));
    expect(screen.getByRole("dialog")).toHaveAccessibleName("Details");
    await userEvent.keyboard("{Escape}");
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });
  it("only renders supplied property facts", () => {
    render(
      <PropertyCard
        property={{
          title: "Fixture property",
          location: "Fixture locality",
          priceLabel: "Price unavailable",
          href: "/fixture",
        }}
      />,
    );
    expect(screen.getByRole("link")).toHaveAttribute("href", "/fixture");
    expect(screen.queryByRole("img")).not.toBeInTheDocument();
    expect(screen.getByText("Image unavailable")).toBeInTheDocument();
  });
  it("discloses illustrative demo photography beside the image", () => {
    render(<PropertyCard property={{ title: "Fixture property", location: "Cebu", priceLabel: "Unknown", href: "/fixture", image: { src: "/fixture.jpg", alt: "Illustrative demo image; photo, not this fictional Cebu property." } }} />);
    expect(screen.getByText("Illustrative demo image")).toBeInTheDocument();
    expect(screen.getByRole("img")).toHaveAttribute("alt", "Illustrative demo image; photo, not this fictional Cebu property.");
  });
  it("labels condo stock imagery without implying it depicts Cebu inventory", () => {
    render(<DevelopmentCard item={{ id: "development-1", slug: "fictional-development", name: "Fictional development", developer: "Demo developer", city: "Cebu City", status: "pre_selling", last_verified_at: null, min_verified_price_minor: null, max_verified_price_minor: null, thumbnail_id: "/condo-thumbnail.jpg", thumbnail_alt: "Illustrative demo image; Tom Fisk stock photo of a multi-storey building in Jakarta, Indonesia, not this fictional development.", thumbnail_provenance: "Tom Fisk · Pexels photo 3027448 · Jakarta, Indonesia · Pexels License" }} />);
    expect(screen.getByRole("img")).toHaveAttribute("alt", expect.stringContaining("not this fictional development"));
    expect(screen.getByText("Illustrative demo image")).toBeInTheDocument();
    expect(screen.getByRole("link")).toHaveAttribute("href", "/condos/fictional-development");
  });
});
