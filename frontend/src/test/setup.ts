import "@testing-library/jest-dom/vitest";

import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";

beforeAll(() => {
  server.listen({ onUnhandledFrame: "error" });
});

beforeEach(async () => {
  await i18n.changeLanguage("de");
});

afterEach(() => {
  server.resetHandlers();
});

afterAll(() => {
  server.close();
});
