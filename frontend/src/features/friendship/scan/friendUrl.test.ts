import { friendPathFrom } from "@/features/friendship/scan/friendUrl";

const origin = "https://geldos.example";
const token = "a".repeat(43);

describe(friendPathFrom, () => {
  it("returns path and query of a same-origin friend url", () => {
    expect(friendPathFrom(`${origin}/f/${token}?e=1&c=abc`, origin)).toBe(
      `/f/${token}?e=1&c=abc`,
    );
  });

  it("accepts a plain link without query", () => {
    expect(friendPathFrom(`${origin}/f/${token}`, origin)).toBe(`/f/${token}`);
  });

  it.each([
    ["foreign origin", `https://evil.example/f/${token}`],
    ["other scheme", `http://geldos.example/f/${token}`],
    ["other path", `${origin}/accounts/1`],
    ["nested path", `${origin}/f/${token}/x`],
    ["missing token", `${origin}/f/`],
    ["credentials", `https://u:p@geldos.example/f/${token}`],
    ["not a url", "hello"],
    ["empty", ""],
  ])("rejects %s", (_name, raw) => {
    expect(friendPathFrom(raw, origin)).toBeNull();
  });
});
