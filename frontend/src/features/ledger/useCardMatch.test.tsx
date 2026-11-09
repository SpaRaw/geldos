import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { renderHook } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import type { JSX, ReactNode } from "react";

import { useCardMatch } from "@/features/ledger/useCardMatch";
import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";

function wrapper({ children }: { readonly children: ReactNode }): JSX.Element {
  return (
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      {children}
    </QueryClientProvider>
  );
}

function mockGroups(): void {
  mockList([{ ...main, card_digits: ["1234"] }]);
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({
        data: [
          { id: 10, name: "Zuhause", settlement_mode: "manual", members: [] },
        ],
        meta: { current_page: 1, last_page: 1, total: 1 },
      }),
    ),
    http.get("/api/v1/shared-accounts/10/pot", () =>
      HttpResponse.json({
        data: { active: true, balance_cents: 0, card_digits: ["5678"] },
      }),
    ),
  );
}

/** Records every request while `action` runs. */
async function requestsDuring(
  action: () => Promise<unknown>,
): Promise<string[]> {
  const seen: string[] = [];
  const record = ({ request }: { readonly request: Request }): void => {
    seen.push(`${request.method} ${request.url}`);
  };
  server.events.on("request:start", record);
  await action();
  server.events.removeListener("request:start", record);

  return seen;
}

describe(useCardMatch, () => {
  it("matches own accounts and pots", async () => {
    mockGroups();
    const { result } = renderHook(useCardMatch, { wrapper });

    await expect(result.current("5678")).resolves.toStrictEqual({
      kind: "pot",
      id: 10,
    });
    await expect(result.current("1234")).resolves.toStrictEqual({
      kind: "account",
      id: main.id,
    });
    await expect(result.current("9999")).resolves.toBeNull();
  });

  it("carries the digits in no request", async () => {
    mockGroups();
    const { result } = renderHook(useCardMatch, { wrapper });

    const seen = await requestsDuring(async () => result.current("4242"));

    expect(seen).not.toHaveLength(0);
    expect(seen.join(" ")).not.toContain("4242");
  });

  it("gives no match when loading fails", async () => {
    mockGroups();
    server.use(
      http.get("/api/v1/accounts", () =>
        HttpResponse.json({}, { status: 500 }),
      ),
    );
    const { result } = renderHook(useCardMatch, { wrapper });

    await expect(result.current("1234")).resolves.toBeNull();
  });

  it("loads nothing for a scan without digits", async () => {
    const { result } = renderHook(useCardMatch, { wrapper });

    const seen = await requestsDuring(async () => result.current(null));

    expect(seen).toHaveLength(0);
  });
});
