import { QueryClientProvider, type QueryClient } from "@tanstack/react-query";
import { render, type RenderResult } from "@testing-library/react";
import { createMemoryRouter, RouterProvider } from "react-router";

import { AppToaster } from "@/app/AppToaster";
import { createQueryClient } from "@/app/query-client";
import { routes } from "@/app/routes";

type MemoryRouter = ReturnType<typeof createMemoryRouter>;

interface RouteRender extends RenderResult {
  readonly router: MemoryRouter;
  readonly queryClient: QueryClient;
}

/** Renders the real route tree at `path` with fresh providers. */
export function renderRoute(path: string): RouteRender {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  const queryClient = createQueryClient();

  const view = render(
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
      <AppToaster />
    </QueryClientProvider>,
  );

  return { ...view, router, queryClient };
}
