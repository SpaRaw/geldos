import { zodResolver } from "@hookform/resolvers/zod";
import { LoaderCircle, Plus } from "lucide-react";
import { useState, type JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { TextField } from "@/features/identity/TextField";
import { FriendsField } from "@/features/shared-accounts/FriendPicker";
import { useCreateSharedAccount } from "@/features/shared-accounts/queries";
import {
  createSharedAccountSchema,
  type CreateSharedAccountValues,
} from "@/features/shared-accounts/schemas";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

const fields = ["name", "member_ids"] as const;

export function CreateSharedAccountDialog(): JSX.Element {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const create = useCreateSharedAccount();
  const form = useForm<CreateSharedAccountValues>({
    resolver: zodResolver(createSharedAccountSchema),
    defaultValues: { name: "", member_ids: [] },
  });

  const onSubmit = async (values: CreateSharedAccountValues): Promise<void> => {
    try {
      await create.mutateAsync(values);
      form.reset();
      setOpen(false);
    } catch (error) {
      // The dialog stays open with the input intact.
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <Button className="h-11">
          <Plus aria-hidden="true" />
          {t("sharedAccounts.create.open")}
        </Button>
      </DialogTrigger>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("sharedAccounts.create.title")}</DialogTitle>
          <DialogDescription>
            {t("sharedAccounts.create.description")}
          </DialogDescription>
        </DialogHeader>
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
            <FriendsField control={form.control} />
            <DialogFooter>
              <Button
                type="submit"
                className="h-11"
                disabled={create.isPending}
                aria-busy={create.isPending}
              >
                {create.isPending ? (
                  <LoaderCircle
                    aria-hidden="true"
                    className="animate-spin motion-reduce:animate-none"
                    data-testid="button-spinner"
                  />
                ) : null}
                {t("sharedAccounts.create.submit")}
              </Button>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  );
}
