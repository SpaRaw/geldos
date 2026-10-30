import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n } from "@/i18n";

const NAME_MAX = 50;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

export const createSharedAccountSchema = z.object({
  name: z
    .string()
    .trim()
    .min(1, message("sharedAccounts.create.nameRequired"))
    .max(NAME_MAX, message("sharedAccounts.create.nameTooLong")),
  member_ids: z
    .array(z.number())
    .min(1, message("sharedAccounts.create.membersRequired")),
});

export const updateSharedAccountSchema = z.object({
  name: z
    .string()
    .trim()
    .min(1, message("sharedAccounts.create.nameRequired"))
    .max(NAME_MAX, message("sharedAccounts.create.nameTooLong")),
  settlement_mode: z.enum(["manual", "automatic"]),
});

export type UpdateSharedAccountValues = z.infer<
  typeof updateSharedAccountSchema
>;

export type CreateSharedAccountValues = z.infer<
  typeof createSharedAccountSchema
>;
