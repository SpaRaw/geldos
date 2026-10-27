import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import type { Account } from "@/features/accounts/api";
import { useRenameAccount } from "@/features/accounts/queries";
import {
  renameAccountSchema,
  type RenameAccountValues,
} from "@/features/accounts/schemas";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

interface RenameAccountDialogProps {
  /** The account to rename; `null` keeps the dialog closed. */
  readonly account: Account | null;
  readonly onClose: () => void;
}

export function RenameAccountDialog({
  account,
  onClose,
}: RenameAccountDialogProps): JSX.Element {
  return (
    <Dialog open={account !== null} onOpenChange={onClose}>
      <DialogContent>
        {account === null ? null : (
          <RenameAccountForm account={account} onDone={onClose} />
        )}
      </DialogContent>
    </Dialog>
  );
}

function RenameAccountForm({
  account,
  onDone,
}: {
  readonly account: Account;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const rename = useRenameAccount();
  const form = useForm<RenameAccountValues>({
    resolver: zodResolver(renameAccountSchema),
    defaultValues: { name: account.name },
  });

  const onSubmit = async (values: RenameAccountValues): Promise<void> => {
    try {
      await rename.mutateAsync({ id: account.id, name: values.name });
      toast.success(t("accounts.rename.success"));
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, ["name"]);
    }
  };

  return (
    <>
      <DialogHeader>
        <DialogTitle>{t("accounts.rename.title")}</DialogTitle>
      </DialogHeader>
      <Form {...form}>
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <TextField
            control={form.control}
            name="name"
            label={t("accounts.fields.name")}
            autoComplete="off"
          />
          <DialogFooter>
            <PendingButton
              type="submit"
              className="min-h-11"
              pending={form.formState.isSubmitting}
            >
              {t("accounts.rename.submit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </Form>
    </>
  );
}
