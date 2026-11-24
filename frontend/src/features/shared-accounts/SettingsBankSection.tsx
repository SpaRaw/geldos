import type { JSX } from "react";

import { useCurrentUser } from "@/features/identity/queries";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { GroupBankCard } from "@/features/shared-accounts/GroupBankCard";

/** GEM-26: balance, pay-in/pay-out and movements in the settings. Renders nothing while the bank account is off. */
export function SettingsBankSection({
  account,
}: {
  readonly account: SharedAccount;
}): JSX.Element | null {
  const me = useCurrentUser().data?.id;

  if (!account.has_bank_account || me === undefined) {
    return null;
  }

  return <GroupBankCard account={account} meId={me} />;
}
