import { z } from "zod";

import { i18n } from "@/i18n";

// Mirrors `UpdateSettingsRequest`: 1-20 letters or digits; empty removes the name.
const paypalMeShape = /^[A-Za-z0-9]{1,20}$/u;

export const paypalSchema = z.object({
  paypal_me_name: z
    .string()
    .trim()
    .refine((value) => value === "" || paypalMeShape.test(value), {
      error: () => i18n.t("settings.paypal.invalid"),
    }),
});

export type PaypalValues = z.infer<typeof paypalSchema>;

export const passwordSchema = z.object({
  password: z
    .string()
    .min(1, { error: () => i18n.t("settings.twoFactor.passwordRequired") }),
});

/** Mirrors `TotpCodeRequest`: exactly six digits. */
export const confirmCodeSchema = z.object({
  code: z
    .string()
    .trim()
    .regex(/^\d{6}$/u, {
      error: () => i18n.t("identity.validation.codeInvalid"),
    }),
});

export type PasswordValues = z.infer<typeof passwordSchema>;
export type ConfirmCodeValues = z.infer<typeof confirmCodeSchema>;
