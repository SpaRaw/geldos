import { GearIcon, PencilSimpleIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { useParams } from "react-router";

import { Button } from "@/components/ui/button";
import { SharedAccountSettingsSheet } from "@/features/shared-accounts/SettingsSheet";

/** Header gear on `/shared/:id`: opens the settings sheet of the group in the URL. */
export function SharedAccountSettingsGear(): JSX.Element | null {
  const { t } = useTranslation();
  const id = Number(useParams()["id"]);

  if (!Number.isInteger(id)) {
    return null;
  }

  return (
    <SharedAccountSettingsSheet
      accountId={id}
      trigger={
        <Button
          variant="ghost"
          className="min-h-11 min-w-11"
          aria-label={t("sharedAccounts.settings.title")}
        >
          <GearIcon aria-hidden="true" className="size-6" />
        </Button>
      }
    />
  );
}

/** Pencil on a group card in the list. */
export function SharedAccountSettingsPencil({
  accountId,
  name,
}: {
  readonly accountId: number;
  readonly name: string;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <SharedAccountSettingsSheet
      accountId={accountId}
      trigger={
        <Button
          variant="ghost"
          className="min-h-11 min-w-11"
          aria-label={t("sharedAccounts.settings.edit", { name })}
        >
          <PencilSimpleIcon aria-hidden="true" className="size-5" />
        </Button>
      }
    />
  );
}
