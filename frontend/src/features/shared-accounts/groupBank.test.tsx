import { screen } from "@testing-library/react";

import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

/** Records every request path while a group screen renders. */
function recordPaths(): string[] {
  const paths: string[] = [];
  server.events.on("request:start", ({ request }) => {
    paths.push(new URL(request.url).pathname);
  });

  return paths;
}

describe("group bank account card (GEM-23, GEM-26)", () => {
  beforeEach(() => {
    mockSession();
  });

  it("shows the bank balance with pay-in and pay-out for a group with a bank account", async () => {
    mockGroup({ bank: { balance_cents: 97500 } });
    renderRoute("/shared/10");

    expect(await screen.findByText(/975,00/u)).toBeVisible();
    expect(screen.getByRole("button", { name: "Einzahlen" })).toBeVisible();
    expect(screen.getByRole("button", { name: "Auszahlen" })).toBeVisible();
  });

  it("shows no pot UI and calls no pot route for a group without a bank account", async () => {
    mockGroup();
    const paths = recordPaths();
    renderRoute("/shared/10");

    await screen.findByRole("heading", { name: "Buchungen" });

    expect(
      screen.queryByRole("button", { name: /Kasse/u }),
    ).not.toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: "Einzahlen" }),
    ).not.toBeInTheDocument();
    expect(paths.filter((path) => path.includes("/pot"))).toStrictEqual([]);
  });
});
