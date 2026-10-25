import { expect, test } from "@playwright/test";
import { z } from "zod";

const manifestSchema = z.object({
  name: z.string(),
  display: z.string(),
  icons: z.array(z.object({ src: z.string(), sizes: z.string() })),
});

test.describe("PWA installability", () => {
  test("links a manifest that declares Geldos as a standalone app with 192 and 512 px icons", async ({
    page,
    request,
  }) => {
    await page.goto("/");

    const link = page.locator('link[rel="manifest"]');
    await expect(link).toHaveCount(1);
    const href = await link.getAttribute("href");
    expect(href).not.toBeNull();
    const manifestUrl = new URL(href ?? "", page.url());

    const response = await request.get(manifestUrl.href);
    expect(response.status()).toBe(200);

    const manifest = manifestSchema.parse(await response.json());
    expect(manifest.name).toBe("Geldos");
    expect(manifest.display).toBe("standalone");

    const sizes = manifest.icons.map((icon) => icon.sizes);
    expect(sizes).toContain("192x192");
    expect(sizes).toContain("512x512");

    for (const icon of manifest.icons) {
      const iconResponse = await request.get(
        new URL(icon.src, manifestUrl).href,
      );
      expect(iconResponse.status()).toBe(200);
    }
  });
});
