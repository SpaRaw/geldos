import { useEffect } from "react";
import { useTranslation } from "react-i18next";
import { useSearchParams } from "react-router";
import { toast } from "sonner";

/** `/?verified=1` (redirect of the mail link): toast once, then drop the parameter. */
export function useVerifiedToast(): void {
  const { t } = useTranslation();
  const [params, setParams] = useSearchParams();
  const verified = params.get("verified") === "1";

  useEffect(() => {
    if (!verified) {
      return;
    }

    toast.success(t("identity.verify.success"), { id: "email-verified" });
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        next.delete("verified");

        return next;
      },
      { replace: true },
    );
  }, [verified, setParams, t]);
}
