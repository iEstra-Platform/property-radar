import { describe, it, expect } from "vitest";
import { boundGridRequest } from "./server-grid";
describe("server grid request", () => {
  it("caps pagination and removes unapproved fields", () => {
    expect(
      boundGridRequest(
        { page: 5000, pageSize: 500 },
        [{ field: "secret", sort: "asc" }],
        { items: [{ field: "secret", operator: "contains", value: "x" }] },
        ["created_at"],
      ),
    ).toEqual({ page: 1000, perPage: 100, sort: [], filter: { items: [] } });
  });
  it("retains allowed sorting", () => {
    expect(
      boundGridRequest(
        { page: 0, pageSize: 25 },
        [{ field: "created_at", sort: "desc" }],
        { items: [] },
        ["created_at"],
      ).sort,
    ).toEqual([{ field: "created_at", sort: "desc" }]);
  });
});
