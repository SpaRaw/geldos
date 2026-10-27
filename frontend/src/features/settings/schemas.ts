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
