import { XIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import type { Member } from "@/features/shared-accounts/membersApi";
import { HolderSelect } from "@/features/shared-accounts/HolderSelect";

interface CardRowProps {
  readonly digits: string;
  readonly holderId: number;
  readonly members: readonly Member[];
  readonly messages: readonly string[];
  readonly onHolder: (holderId: number) => void;
  readonly onRemove: () => void;
}

export function CardRow({
  digits,
  holderId,
  members,
  messages,
  onHolder,
  onRemove,
}: CardRowProps): JSX.Element {
  const { t } = useTranslation();
  const masked = `••••${digits}`;

  return (
    <li className="flex flex-col gap-1">
      <div className="flex items-center gap-2 rounded-md border pl-3">
        <span className="tabular-nums">{masked}</span>
        <span className="ml-auto min-w-0 flex-1 sm:flex-none">
          <HolderSelect
            label={t("sharedAccounts.cards.holderOf", { digits: masked })}
            value={holderId}
            members={members}
            onChange={onHolder}
          />
        </span>
        <Button
          type="button"
          variant="ghost"
          size="icon"
          className="size-11"
          aria-label={t("sharedAccounts.cards.remove", { digits: masked })}
          onClick={onRemove}
        >
          <XIcon aria-hidden />
        </Button>
      </div>
      {messages.map((message) => (
        <p key={message} role="alert" className="text-sm text-destructive">
          {message}
        </p>
      ))}
    </li>
  );
}
