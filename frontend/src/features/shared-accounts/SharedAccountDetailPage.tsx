import { isAxiosError } from "axios";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link, useParams } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { useSharedAccount } from "@/features/shared-accounts/queries";

const NOT_FOUND = 404;
const tabs = ["transactions", "balances", "settings"] as const;

/** Detail shell: members plus tab slots that later tickets fill. */
export function SharedAccountDetailPage(): JSX.Element {
  const { t } = useTranslation();
  const params = useParams();
  const id = Number(params["id"]);
  const account = useSharedAccount(id);

  if (account.isPending) {
    return <Skeleton className="h-24 w-full" />;
  }

  if (account.isError) {
    const missing =
      isAxiosError(account.error) &&
      account.error.response?.status === NOT_FOUND;

    return (
      <section className="flex flex-col items-start gap-2">
        <p role="alert">
          {missing
            ? t("sharedAccounts.detail.notFound")
            : t("sharedAccounts.detail.error")}
        </p>
        {missing ? null : (
          <Button
            variant="outline"
            className="h-11"
            onClick={() => {
              void account.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        )}
        <Link to="/shared" className="text-sm underline">
          {t("sharedAccounts.detail.back")}
        </Link>
      </section>
    );
  }

  return (
    <section className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-2xl font-semibold">
          {account.data.name}
        </h1>
        <h2 className="mt-2 text-sm font-medium text-muted-foreground">
          {t("sharedAccounts.detail.members")}
        </h2>
        <ul className="flex flex-wrap gap-2">
          {account.data.members.map((member) => (
            <li
              key={member.id}
              className="rounded-full border px-3 py-1 text-sm"
            >
              {member.username}
            </li>
          ))}
        </ul>
      </div>
      <Tabs defaultValue="transactions">
        <TabsList className="h-11 w-full" variant="line">
          {tabs.map((tab) => (
            <TabsTrigger key={tab} value={tab} className="h-11">
              {t(`sharedAccounts.tabs.${tab}`)}
            </TabsTrigger>
          ))}
        </TabsList>
        {tabs.map((tab) => (
          <TabsContent key={tab} value={tab}>
            <p className="text-sm text-muted-foreground">
              {t("placeholder.comingSoon")}
            </p>
          </TabsContent>
        ))}
      </Tabs>
    </section>
  );
}
