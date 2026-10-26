import { safeNextPath } from "@/features/identity/safeNextPath";

describe(safeNextPath, () => {
  it.each([
    ["/accounts", "/accounts"],
    ["/accounts?tab=a#top", "/accounts?tab=a#top"],
    ["/", "/"],
  ])("keeps the same-origin path %s", (raw, expected) => {
    expect(safeNextPath(raw)).toBe(expected);
  });

  it.each([
    null,
    "",
    "//evil.com",
    "//evil.com/path",
    "https://evil.com",
    "http://localhost/accounts",
    "javascript:alert(1)",
    "/\\evil.com",
    "\\\\evil.com",
    "/\t/evil.com",
    "/\n/evil.com",
    "accounts",
    "/.//evil.com",
    "/a/..//evil.com",
    "/%2e%2e//evil.com",
  ])("falls back to / for %j", (raw) => {
    expect(safeNextPath(raw)).toBe("/");
  });
});
