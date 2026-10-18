import { resources, supportedLanguages } from "@/i18n";

function keyPaths(value: unknown, prefix = ""): string[] {
  if (typeof value !== "object" || value === null) {
    return [prefix];
  }

  return Object.entries(value).flatMap(([key, child]) =>
    keyPaths(child, prefix === "" ? key : `${prefix}.${key}`),
  );
}

describe("locales", () => {
  it.each(supportedLanguages)(
    "%s defines exactly the same keys as German",
    (language) => {
      expect(keyPaths(resources[language]).toSorted()).toStrictEqual(
        keyPaths(resources.de).toSorted(),
      );
    },
  );
});
