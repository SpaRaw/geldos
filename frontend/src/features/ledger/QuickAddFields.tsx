import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { PendingButton } from "@/components/form/PendingButton";
import { primaryOutline } from "@/features/ledger/formStyles";

/** Save button pinned to the bottom of the scrolling sheet. */
export function SubmitFooter({
  pending,
}: {
  readonly pending: boolean;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex flex-col bg-card px-4 pt-2 pb-4">
      <PendingButton
        type="submit"
        variant="outline"
        className={primaryOutline}
        pending={pending}
      >
        {t("ledger.quickAdd.submit")}
      </PendingButton>
    </div>
  );
}
