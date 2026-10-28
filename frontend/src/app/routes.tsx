import type { RouteObject } from "react-router";

import { AppLayout } from "@/app/AppLayout";
import { NotFoundPage } from "@/app/NotFoundPage";
import { PlaceholderPage } from "@/app/PlaceholderPage";
import { AccountsPage } from "@/features/accounts/AccountsPage";
import { FriendLinkLandingPage } from "@/features/friendship/FriendLinkLandingPage";
import { FriendsPage } from "@/features/friendship/FriendsPage";
import { AuthLayout } from "@/features/identity/AuthLayout";
import { ForgotPasswordPage } from "@/features/identity/ForgotPasswordPage";
import { ResetPasswordPage } from "@/features/identity/ResetPasswordPage";
import { GuestOnly } from "@/features/identity/GuestOnly";
import { LoginPage } from "@/features/identity/LoginPage";
import { NotificationsPage } from "@/features/notifications/NotificationsPage";
import { RegisterPage } from "@/features/identity/RegisterPage";
import { SharedAccountDetailPage } from "@/features/shared-accounts/SharedAccountDetailPage";
import { SharedAccountsPage } from "@/features/shared-accounts/SharedAccountsPage";
import { RequireAuth } from "@/features/identity/RequireAuth";
import { SettingsPage } from "@/features/settings/SettingsPage";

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
            element: <AccountsPage />,
          },
          {
            path: "shared",
            element: <SharedAccountsPage />,
          },
          { path: "shared/:id", element: <SharedAccountDetailPage /> },
          {
            path: "friends",
            element: <FriendsPage />,
          },
          { path: "f/:token", element: <FriendLinkLandingPage /> },
          { path: "notifications", element: <NotificationsPage /> },
          {
            path: "settings",
            element: <SettingsPage />,
          },
          { path: "*", element: <NotFoundPage /> },
        ],
      },
    ],
  },
];
