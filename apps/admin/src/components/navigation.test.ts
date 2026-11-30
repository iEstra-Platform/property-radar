import { describe, expect, it } from "vitest";
import { visibleNavigation } from "./navigation";
describe("console navigation", () => {
 it("only exposes permitted destinations and removes empty groups", () => {
  const groups=visibleNavigation(["admin.access","condo.read"]);
  expect(groups.map(group=>group.label)).toEqual(["Overview","Condominiums","Security"]);
  expect(groups.flatMap(group=>group.items).some(item=>item.href==="/condo-sources")).toBe(true);
  expect(groups.flatMap(group=>group.items).some(item=>item.href==="/users")).toBe(false);
 });
});
