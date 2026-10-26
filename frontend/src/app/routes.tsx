import type { RouteObject } from "react-router";

import { AppLayout } from "@/app/AppLayout";
import { NotFoundPage } from "@/app/NotFoundPage";
import { PlaceholderPage } from "@/app/PlaceholderPage";
import { AuthLayout } from "@/features/identity/AuthLayout";
import { ForgotPasswordPage } from "@/features/identity/ForgotPasswordPage";
import { ResetPasswordPage } from "@/features/identity/ResetPasswordPage";
import { GuestOnly } from "@/features/identity/GuestOnly";
import { LoginPage } from "@/features/identity/LoginPage";
import { RegisterPage } from "@/features/identity/RegisterPage";
import { RequireAuth } from "@/features/identity/RequireAuth";

// Destinations mirror `navItems` in `@/app/nav`. Feature tickets replace the placeholder elements.
export const routes: RouteObject[] = [
  {
    // Public pages: a signed-in user is sent on to `next` or `/`.
    element: <GuestOnly />,
    children: [
      {
        element: <AuthLayout />,
        children: [
          {
            path: "login",
            handle: { placeholderHeight: "h-120" },
            element: <LoginPage />,
          },
          {
            path: "register",
            handle: { placeholderHeight: "h-138" },
            element: <RegisterPage />,
          },
          {
            path: "forgot-password",
            handle: { placeholderHeight: "h-89" },
            element: <ForgotPasswordPage />,
          },
          {
            path: "reset-password",
            handle: { placeholderHeight: "h-105" },
            element: <ResetPasswordPage />,
          },
        ],
      },
    ],
  },
  {
    // App pages: a guest is sent to `/login?next=<path>`.
    element: <RequireAuth />,
    children: [
      {
        path: "/",
        element: <AppLayout />,
        children: [
          {
            index: true,
            element: <PlaceholderPage titleKey="nav.overview" />,
          },
          {
            path: "accounts",
            element: <PlaceholderPage titleKey="nav.accounts" />,
          },
          {
            path: "shared",
            element: <PlaceholderPage titleKey="nav.shared" />,
          },
          {
            path: "friends",
            element: <PlaceholderPage titleKey="nav.friends" />,
          },
          {
            path: "settings",
            element: <PlaceholderPage titleKey="nav.settings" />,
          },
          { path: "*", element: <NotFoundPage /> },
        ],
      },
    ],
  },
];
