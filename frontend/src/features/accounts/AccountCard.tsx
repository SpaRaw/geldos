import {
  ArchiveIcon,
  ArchiveRestoreIcon,
  CreditCardIcon,
  PencilIcon,
} from "lucide-react";
import type { JSX, ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import type { Account } from "@/features/accounts/api";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface AccountCardProps {
  readonly account: Account;
  readonly onRename: (account: Account) => void;
  readonly onCardDigits: (account: Account) => void;
  readonly onArchive: (account: Account) => void;
  readonly onUnarchive: (account: Account) => void;
}

function IconAction({
  label,
  onClick,
  children,
}: {
  readonly label: string;
  readonly onClick: () => void;
  readonly children: ReactNode;
}): JSX.Element {
  return (
    <Button
      variant="ghost"
      size="icon"
      className="size-11"
      aria-label={label}
      onClick={onClick}
    >
      {children}
    </Button>
  );
}

/** One private account: name, balance, badges and the actions that apply to it. */
export function AccountCard({
  account,
  onRename,
  onCardDigits,
  onArchive,
  onUnarchive,
}: AccountCardProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const archived = account.archived_at !== null;
  const name = { name: account.name };

  return (
    <li>
      <Card>
        <CardContent className="flex items-center gap-3">
          <div className="flex min-w-0 flex-1 flex-col gap-1">
            <div className="flex flex-wrap items-center gap-2">
              <Link
                to={`/accounts/${String(account.id)}`}
                className="inline-flex min-h-11 items-center truncate font-medium hover:underline"
              >
                {account.name}
              </Link>
              {account.is_main ? <Badge>{t("accounts.main")}</Badge> : null}
              {archived ? (
                <Badge variant="outline">{t("accounts.archivedBadge")}</Badge>
              ) : null}
            </div>
            <span className="text-right text-lg font-semibold tabular-nums">
              {formatCents(
                account.balance_cents,
                toSupportedLanguage(i18n.resolvedLanguage),
              )}
            </span>
          </div>
          {archived ? (
            <IconAction
              label={t("accounts.unarchive.action", name)}
              onClick={() => {
                onUnarchive(account);
              }}
            >
              <ArchiveRestoreIcon aria-hidden />
            </IconAction>
          ) : (
            <>
              <IconAction
                label={t("accounts.rename.action", name)}
                onClick={() => {
                  onRename(account);
                }}
              >
                <PencilIcon aria-hidden />
              </IconAction>
              <IconAction
                label={t("accounts.cardDigits.action", name)}
                onClick={() => {
                  onCardDigits(account);
                }}
              >
                <CreditCardIcon aria-hidden />
              </IconAction>
              {account.is_main ? null : (
                <IconAction
                  label={t("accounts.archive.action", name)}
                  onClick={() => {
                    onArchive(account);
                  }}
                >
                  <ArchiveIcon aria-hidden />
                </IconAction>
              )}
            </>
          )}
        </CardContent>
      </Card>
    </li>
  );
}
