import type { RouteObject } from "react-router";

import { AppLayout } from "@/app/AppLayout";
import { HomePage } from "@/app/HomePage";
import { NotFoundPage } from "@/app/NotFoundPage";

export const routes: RouteObject[] = [
  {
    path: "/",
    element: <AppLayout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: "*", element: <NotFoundPage /> },
    ],
  },
];
