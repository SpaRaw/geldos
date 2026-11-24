import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { PendingButton } from "@/components/form/PendingButton";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { AddCardRow } from "@/features/shared-accounts/AddCardRow";
import { rowMessages } from "@/features/shared-accounts/cardErrors";
import { CardRow } from "@/features/shared-accounts/GroupCardRow";
import { useGroupCardsForm } from "@/features/shared-accounts/useGroupCardsForm";

/** Group cards of the shared bank account (GEM-24): card endings with their holder, saved as one set. */
export function GroupCardsSection({
  account,
  onDone,
}: {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const cards = useGroupCardsForm(account, onDone);

  return (
    <section className="flex flex-col gap-2">
      <h3 className="text-sm font-medium">{t("sharedAccounts.cards.title")}</h3>
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.cards.hint")}
      </p>
      <form noValidate className="flex flex-col gap-3" onSubmit={cards.submit}>
        {cards.fields.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {t("sharedAccounts.cards.empty")}
          </p>
        ) : (
          <ul
            aria-label={t("sharedAccounts.cards.list")}
            className="flex flex-col gap-2"
          >
            {cards.fields.map((field, index) => (
              <CardRow
                key={field.id}
                digits={field.digits}
                holderId={field.holder_id}
                members={account.members}
                messages={rowMessages(cards.serverErrors, index)}
                onHolder={(holderId) => {
                  cards.setHolder(index, holderId);
                }}
                onRemove={() => {
                  cards.removeAt(index);
                }}
              />
            ))}
          </ul>
        )}
        {cards.listErrors.map((message) => (
          <p key={message} role="alert" className="text-sm text-destructive">
            {message}
          </p>
        ))}
        <AddCardRow
          members={account.members}
          digitsInUse={cards.fields.map((field) => field.digits)}
          onAdd={cards.add}
        />
        <PendingButton
          type="submit"
          variant="outline"
          className="h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
          pending={cards.pending}
        >
          {t("sharedAccounts.cards.submit")}
        </PendingButton>
      </form>
    </section>
  );
}
