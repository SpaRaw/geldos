// Type scale: text-sm/base/lg/2xl, plus text-xs for the bottom tab bar labels only
// (.claude/agents/ui-designer.md). shadcn primitives in src/components/ui are not checked.
const sources = import.meta.glob<string>(
  [
    "/src/app/**/*.{ts,tsx}",
    "/src/features/**/*.{ts,tsx}",
    "!**/*.test.{ts,tsx}",
  ],
  { query: "?raw", import: "default", eager: true },
);

describe("type scale", () => {
  it("scans the app and feature sources", () => {
    expect(Object.keys(sources)).toContain("/src/app/MainNav.tsx");
  });

  it("uses text-xs only for the bottom tab bar labels", () => {
    const users = Object.entries(sources)
      .filter(([, code]) => /\btext-xs\b/u.test(code))
      .map(([path]) => path);

    expect(users).toStrictEqual(["/src/app/MainNav.tsx"]);
  });
});
