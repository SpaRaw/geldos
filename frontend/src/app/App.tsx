import { QueryClientProvider } from "@tanstack/react-query";
import { type JSX, useState } from "react";
import { createBrowserRouter, RouterProvider } from "react-router";

import { AppToaster } from "@/app/AppToaster";
import { createQueryClient } from "@/app/query-client";
import { routes } from "@/app/routes";

const router = createBrowserRouter(routes);

export function App(): JSX.Element {
  const [queryClient] = useState(createQueryClient);

  return (
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
      <AppToaster />
    </QueryClientProvider>
  );
}
