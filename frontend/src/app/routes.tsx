import type { RouteObject } from "react-router";

import { AppLayout } from "@/app/AppLayout";
import { NotFoundPage } from "@/app/NotFoundPage";
import { AccountDetailPage } from "@/features/accounts/AccountDetailPage";
import { AccountsPage } from "@/features/accounts/AccountsPage";
import { AddFriendPage } from "@/features/friendship/AddFriendPage";
import { FriendLinkLandingPage } from "@/features/friendship/FriendLinkLandingPage";
import { FriendsPage } from "@/features/friendship/FriendsPage";
import { AuthLayout } from "@/features/identity/AuthLayout";
import { ForgotPasswordPage } from "@/features/identity/ForgotPasswordPage";
import { ResetPasswordPage } from "@/features/identity/ResetPasswordPage";
import { GuestOnly } from "@/features/identity/GuestOnly";
import { LoginPage } from "@/features/identity/LoginPage";
import { RegisterPage } from "@/features/identity/RegisterPage";
import { DashboardPage } from "@/features/ledger/DashboardPage";
import { SharedAccountDetailPage } from "@/features/shared-accounts/SharedAccountDetailPage";
import { SharedAccountsPage } from "@/features/shared-accounts/SharedAccountsPage";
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
            handle: { titleKey: "nav.overview" },
            element: <DashboardPage />,
          },
          {
            path: "accounts",
            handle: { titleKey: "nav.accounts" },
            element: <AccountsPage />,
          },
          {
            path: "accounts/:id",
            handle: { titleKey: "nav.accounts", back: "/accounts" },
            element: <AccountDetailPage />,
          },
          {
            path: "shared",
            handle: { titleKey: "nav.shared" },
            element: <SharedAccountsPage />,
          },
          {
            path: "shared/:id",
            handle: {
              titleKey: "nav.shared",
              back: "/shared",
              sharedAccountSettings: true,
              sharedExpense: true,
            },
            element: <SharedAccountDetailPage />,
          },
          {
            path: "friends",
            handle: { titleKey: "nav.friends" },
            element: <FriendsPage />,
          },
          {
            path: "friends/add",
            handle: { titleKey: "friendship.add.title", back: "/friends" },
            element: <AddFriendPage />,
          },
          {
            path: "f/:token",
            handle: { titleKey: "friendship.landing.title", back: "/friends" },
            element: <FriendLinkLandingPage />,
          },
          {
            path: "*",
            handle: { titleKey: "notFound.title" },
            element: <NotFoundPage />,
          },
        ],
      },
    ],
  },
];
