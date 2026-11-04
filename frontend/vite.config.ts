import { fileURLToPath, URL } from "node:url";

import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { VitePWA, type VitePWAOptions } from "vite-plugin-pwa";
import { defineConfig } from "vitest/config";

import { ocrAssets } from "./vite/ocrAssets.ts";

const backendUrl = process.env["GELDOS_BACKEND_URL"] ?? "http://localhost:8000";

const workbox: Partial<VitePWAOptions["workbox"]> = {
  navigateFallback: "/spa/index.html",
  navigateFallbackDenylist: [/^\/api\//u, /^\/sanctum\//u],
  // OCR works offline from the first start (OCR-01): engine and language data are precached (~8 MB).
  // Only the plain core for devices without SIMD is cached on first use instead.
  globPatterns: ["**/*.{js,css,html,svg,png,webp,woff2}", "ocr/*.gz"],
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

// The production build is served by Laravel from backend/public/spa (same origin as the API, see Requirements §2).
export default defineConfig(({ command }) => ({
  base: command === "build" ? "/spa/" : "/",
  plugins: [
    react(),
    tailwindcss(),
    ocrAssets(),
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
    outDir: "../backend/public/spa",
    emptyOutDir: true,
    sourcemap: true,
  },
  test: {
    globals: true,
    environment: "jsdom",
    setupFiles: ["./src/test/setup.ts"],
    include: ["src/**/*.test.{ts,tsx}"],
    // Phosphor ships thousands of modules behind one barrel; pre-bundle it so test workers import it fast.
    deps: {
      optimizer: { web: { enabled: true, include: ["@phosphor-icons/react"] } },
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
}));
