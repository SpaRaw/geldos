import type { RouteObject } from "react-router";

import { AppLayout } from "@/app/AppLayout";
import { NotFoundPage } from "@/app/NotFoundPage";
import { PlaceholderPage } from "@/app/PlaceholderPage";

// Destinations mirror `navItems` in `@/app/nav`. Feature tickets replace the placeholder elements.
export const routes: RouteObject[] = [
  {
    path: "/",
    element: <AppLayout />,
    children: [
      { index: true, element: <PlaceholderPage titleKey="nav.overview" /> },
      {
        path: "accounts",
        element: <PlaceholderPage titleKey="nav.accounts" />,
      },
      { path: "shared", element: <PlaceholderPage titleKey="nav.shared" /> },
      { path: "friends", element: <PlaceholderPage titleKey="nav.friends" /> },
      {
        path: "settings",
        element: <PlaceholderPage titleKey="nav.settings" />,
      },
      { path: "*", element: <NotFoundPage /> },
    ],
  },
];
