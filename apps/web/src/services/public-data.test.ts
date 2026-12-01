import { afterEach, describe, expect, it, vi } from "vitest";
import { getPublicData } from "./public-data";
afterEach(() => vi.unstubAllGlobals());
describe("public feed states", () => {
  it("treats malformed successful responses as unavailable rather than empty", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue({ ok: true, json: async () => ({ data: null }) }));
    expect(await getPublicData("/properties", { fresh: true })).toEqual({ data: [], unavailable: true });
  });
});
