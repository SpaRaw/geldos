import { useMutation, useQueryClient } from "@tanstack/react-query";
import { CircleNotchIcon, SignOutIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { logout } from "@/features/identity/api";
import { currentUserKey } from "@/features/identity/queries";

/** Ends the session, drops every cached query (no data of the old user stays) and shows the login page. */
export function LogoutButton(): JSX.Element {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const mutation = useMutation({
    mutationFn: logout,
    onSuccess: async () => {
      queryClient.clear();
      queryClient.setQueryData(currentUserKey, null);
      await navigate("/login", { replace: true });
    },
    onError: () => {
      toast.error(t("errors.generic"));
    },
  });

  return (
    <Button
      variant="outline"
      className="min-h-11 w-full border-border"
      disabled={mutation.isPending}
      aria-busy={mutation.isPending}
      onClick={() => {
        mutation.mutate();
      }}
    >
      {mutation.isPending ? (
        <CircleNotchIcon
          aria-hidden="true"
          className="animate-spin motion-reduce:animate-none"
          data-testid="button-spinner"
        />
      ) : (
        <SignOutIcon aria-hidden="true" />
      )}
      <span>{t("identity.logout")}</span>
    </Button>
  );
}
