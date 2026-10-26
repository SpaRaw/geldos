import { z } from "zod";

import { supportedLanguages } from "@/i18n";
import { http } from "@/lib/api/http";

export const settingsSchema = z.object({
  locale: z.enum(supportedLanguages),
  paypal_me_name: z.string().nullable(),
});

export type Settings = z.infer<typeof settingsSchema>;

/** Fields the client may change; `paypal_me_name: ""` or `null` removes the name. */
export interface SettingsChanges {
  readonly locale?: Settings["locale"];
  readonly paypal_me_name?: string | null;
}

export async function fetchSettings(): Promise<Settings> {
  const response = await http.get<unknown>("/settings");

  return settingsSchema.parse(response.data);
}

export async function updateSettings(
  changes: SettingsChanges,
): Promise<Settings> {
  const response = await http.patch<unknown>("/settings", changes);

  return settingsSchema.parse(response.data);
}
