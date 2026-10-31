import "@testing-library/jest-dom/vitest";
import { configure } from "@testing-library/react";

import { http, HttpResponse } from "msw";
import { toast } from "sonner";

import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { mockSession, mockSettings } from "@/test/session";

// The first render in a worker pays the cold import cost of the whole shell (more so under coverage).
configure({ asyncUtilTimeout: 4000 });

beforeAll(() => {
  server.listen({ onUnhandledFrame: "error" });
});

beforeEach(async () => {
  await i18n.changeLanguage("de");
  // Signed-in by default so shell tests reach the guarded routes; identity tests override it.
  mockSession();
  mockSettings();
  // The shell header bell polls this on every authenticated page.
  server.use(
    http.get("/api/v1/notifications/unread-count", () =>
      HttpResponse.json({ count: 0 }),
    ),
  );
  // The accounts page lists recurring rules on every visit.
  server.use(
    http.get("/api/v1/recurring-transactions", () =>
      HttpResponse.json({ data: [] }),
    ),
  );
  // The shell reads the savings goals on every account page (quick-add context of the FAB).
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
  );
  // jsdom has no matchMedia; sonner's "system" theme reads it.
  vi.stubGlobal("matchMedia", (query: string) => ({
    matches: false,
    media: query,
    onchange: null,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
    addListener: vi.fn(),
    removeListener: vi.fn(),
    dispatchEvent: vi.fn(),
  }));
});

afterEach(() => {
  server.resetHandlers();
  // The toast store is global: a toast must not leak into the next test.
  toast.dismiss();
});

afterAll(() => {
  server.close();
});
