import { zodResolver } from "@hookform/resolvers/zod";
import { useState, type JSX, type ReactNode } from "react";
import { useForm, type Control } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { Button } from "@/components/ui/button";
import { Dialog, DialogTrigger } from "@/components/ui/dialog";
import { Form, FormField, FormItem, FormMessage } from "@/components/ui/form";
import { Skeleton } from "@/components/ui/skeleton";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { GroupCardsSection } from "@/features/shared-accounts/GroupCardsSection";
import { BankAccountChoice } from "@/features/shared-accounts/BankAccountChoice";
import { LeaveGroupSection } from "@/features/shared-accounts/LeaveGroupSection";
import {
  useSharedAccount,
  useUpdateSharedAccount,
} from "@/features/shared-accounts/queries";
import { RadioOption } from "@/features/shared-accounts/RadioOption";
import { SettingsBankSection } from "@/features/shared-accounts/SettingsBankSection";
import { SettlementSection } from "@/features/shared-accounts/SettlementSection";
import {
  MembersSection,
  TargetAccountSection,
} from "@/features/shared-accounts/SettingsSections";
import {
  updateSharedAccountSchema,
  type UpdateSharedAccountValues,
} from "@/features/shared-accounts/schemas";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

const fields = ["name", "settlement_mode", "has_bank_account"] as const;
const modes = ["manual", "automatic"] as const;

interface BodyProps {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}

function SettlementModeField({
  control,
}: {
  readonly control: Control<UpdateSharedAccountValues>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="settlement_mode"
      render={({ field }) => (
        <FormItem>
          <p id="settlement-mode-label" className="text-sm font-medium">
            {t("sharedAccounts.settings.mode")}
          </p>
          <div
            role="radiogroup"
            aria-labelledby="settlement-mode-label"
            className="flex flex-col gap-2"
          >
            {modes.map((mode) => (
              <RadioOption
                key={mode}
                name="settlement_mode"
                label={t(`sharedAccounts.settings.modes.${mode}`)}
                hint={t(`sharedAccounts.settings.modeHints.${mode}`)}
                checked={field.value === mode}
                onSelect={() => {
                  field.onChange(mode);
                }}
              />
            ))}
          </div>
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

function SettingsForm({ account, onDone }: BodyProps): JSX.Element {
  const { t } = useTranslation();
  const update = useUpdateSharedAccount(account.id);
  const form = useForm<UpdateSharedAccountValues>({
    resolver: zodResolver(updateSharedAccountSchema),
    defaultValues: {
      name: account.name,
      settlement_mode:
        account.settlement_mode === "automatic" ? "automatic" : "manual",
      has_bank_account: account.has_bank_account,
    },
  });

  const onSubmit = async (values: UpdateSharedAccountValues): Promise<void> => {
    try {
      await update.mutateAsync(values);
      toast.success(t("sharedAccounts.settings.saved"));
      onDone();
    } catch (error) {
      // The sheet stays open with the input intact.
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          void form.handleSubmit(onSubmit)(event);
        }}
      >
        <TextField
          control={form.control}
          name="name"
          label={t("sharedAccounts.create.name")}
          autoComplete="off"
        />
        <SettlementModeField control={form.control} />
        <FormField
          control={form.control}
          name="has_bank_account"
          render={({ field }) => (
            <FormItem>
              <BankAccountChoice
                value={field.value}
                onChange={field.onChange}
              />
              <FormMessage />
            </FormItem>
          )}
        />
        <PendingButton
          type="submit"
          variant="outline"
          className="h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
          pending={update.isPending}
        >
          {t("sharedAccounts.settings.submit")}
        </PendingButton>
      </form>
    </Form>
  );
}

function SettingsBody({
  accountId,
  onDone,
}: {
  readonly accountId: number;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const account = useSharedAccount(accountId);

  if (account.isPending) {
    return <Skeleton className="h-40 w-full" data-testid="settings-skeleton" />;
  }

  if (account.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert" className="text-sm text-destructive">
          {t("sharedAccounts.detail.error")}
        </p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void account.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <>
      <SettingsForm account={account.data} onDone={onDone} />
      <SettingsBankSection account={account.data} />
      <SettlementSection account={account.data} />
      {account.data.has_bank_account ? (
        <GroupCardsSection account={account.data} onDone={onDone} />
      ) : null}
      <MembersSection account={account.data} onDone={onDone} />
      <TargetAccountSection account={account.data} onDone={onDone} />
      <LeaveGroupSection account={account.data} onDone={onDone} />
    </>
  );
}

interface SharedAccountSettingsSheetProps {
  readonly accountId: number;
  /** The button that opens the sheet (rendered through `DialogTrigger asChild`). */
  readonly trigger: ReactNode;
}

/** Group settings (GEM-08, VER-05, GEM-09): name, settlement mode, invite friends, own target account, leave. */
export function SharedAccountSettingsSheet({
  accountId,
  trigger,
}: SharedAccountSettingsSheetProps): JSX.Element {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>{trigger}</DialogTrigger>
      <BottomSheet title={t("sharedAccounts.settings.title")}>
        <SettingsBody
          accountId={accountId}
          onDone={() => {
            setOpen(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}
