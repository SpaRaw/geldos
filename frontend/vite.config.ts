import { fileURLToPath, URL } from "node:url";

import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { loadEnv } from "vite";
import { VitePWA, type VitePWAOptions } from "vite-plugin-pwa";
import { defineConfig } from "vitest/config";

import { ocrAssets } from "./vite/ocrAssets.ts";
import { apiOriginFrom, spaHosting } from "./vite/spaHosting.ts";

const backendUrl = process.env["GELDOS_BACKEND_URL"] ?? "http://localhost:8000";
const root = fileURLToPath(new URL(".", import.meta.url));

const workbox: Partial<VitePWAOptions["workbox"]> = {
  navigateFallback: "/index.html",
  // OCR works offline from the first start (OCR-01): engine, language data and PDF decoders are precached (~10 MB).
  // Only the plain core for devices without SIMD is cached on first use instead.
  globPatterns: [
    "**/*.{js,css,html,svg,png,webp,woff2}",
    "ocr/*.gz",
    "ocr/*.wasm",
  ],
  globIgnores: ["**/node_modules/**/*", "ocr/tesseract-core-lstm.wasm.js"],
  maximumFileSizeToCacheInBytes: 5 * 1024 * 1024,
  runtimeCaching: [
    {
      urlPattern: /\/ocr\/tesseract-core-lstm\.wasm\.js$/u,
      handler: "CacheFirst",
      options: { cacheName: "ocr-fallback" },
    },
  ],
};

// The production build in dist/ is a static site on its own host (app.sparaw.de); the API runs on VITE_API_URL
// (api.sparaw.de, Requirements §2). `npm run dev` stays same-origin through the proxy below.
export default defineConfig(({ mode }) => {
  const apiOrigin = apiOriginFrom(loadEnv(mode, root, "VITE_")["VITE_API_URL"]);

  return {
    plugins: [
      react(),
      tailwindcss(),
      ocrAssets(),
      spaHosting(apiOrigin),
      VitePWA({
        registerType: "autoUpdate",
        injectRegister: false,
        scope: "/",
        pwaAssets: { config: true },
        manifest: {
          id: "/",
          name: "Geldos",
          short_name: "Geldos",
          description: "Konten, Budget und geteilte Ausgaben.",
          lang: "de",
          start_url: "/",
          scope: "/",
          display: "standalone",
          theme_color: "#0f172a",
          background_color: "#ffffff",
        },
        workbox,
      }),
    ],
    resolve: {
      alias: {
        "@": fileURLToPath(new URL("./src", import.meta.url)),
      },
    },
    server: {
      port: 5173,
      strictPort: true,
      proxy: {
        "/api": { target: backendUrl, changeOrigin: false },
        "/sanctum": { target: backendUrl, changeOrigin: false },
      },
    },
    build: {
      sourcemap: true,
    },
    test: {
      globals: true,
      environment: "jsdom",
      setupFiles: ["./src/test/setup.ts"],
      include: ["src/**/*.test.{ts,tsx}", "vite/**/*.test.ts"],
      // Phosphor ships thousands of modules behind one barrel; pre-bundle it so test workers import it fast.
      deps: {
        optimizer: {
          web: { enabled: true, include: ["@phosphor-icons/react"] },
        },
      },
      restoreMocks: true,
      unstubEnvs: true,
      unstubGlobals: true,
      coverage: {
        provider: "v8",
        reporter: ["text", "html"],
        skipFull: true,
        include: ["src/**/*.{ts,tsx}"],
        exclude: [
          "src/**/*.test.{ts,tsx}",
          "src/test/**",
          "src/main.tsx",
          "src/components/ui/**",
          "src/**/*.d.ts",
        ],
        thresholds: { lines: 90, functions: 90, branches: 90, statements: 90 },
      },
    },
  };
});
