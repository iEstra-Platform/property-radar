import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { DiscoveryForm } from "../features/search/discovery-form";
import { ErrorState } from "./molecules/states";
import { PropertyCard } from "./organisms/property-card";
import { Dialog } from "./molecules/dialog";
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
});
