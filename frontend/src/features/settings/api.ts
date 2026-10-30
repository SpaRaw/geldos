import { z } from "zod";

import { supportedLanguages } from "@/i18n";
import { http } from "@/lib/api/http";

export const settingsSchema = z.object({
  locale: z.enum(supportedLanguages),
  paypal_me_name: z.string().nullable(),
  two_factor: z.enum(["totp", "email"]).nullable(),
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

const totpSetupSchema = z.object({
  secret: z.string(),
  otpauth_url: z.string(),
});

export type TotpSetup = z.infer<typeof totpSetupSchema>;

/** Starts the authenticator setup. The secret is for the setup dialog only. */
export async function startTotpSetup(password: string): Promise<TotpSetup> {
  const response = await http.post<unknown>("/two-factor/totp", { password });

  return totpSetupSchema.parse(response.data);
}

export async function confirmTotpSetup(code: string): Promise<void> {
  await http.post("/two-factor/totp/confirm", { code });
}

export async function enableEmailTwoFactor(password: string): Promise<void> {
  await http.post("/two-factor/email", { password });
}

export async function disableTwoFactor(password: string): Promise<void> {
  await http.delete("/two-factor", { data: { password } });
}

const avatarSchema = z.object({ avatar_url: z.string().nullable() });

/** Sends the picture as multipart form data; returns the URL of the stored (resized) picture. */
export async function uploadAvatar(file: File): Promise<string | null> {
  const body = new FormData();
  body.append("avatar", file);
  const response = await http.post<unknown>("/profile/avatar", body);

  return avatarSchema.parse(response.data).avatar_url;
}

export async function removeAvatar(): Promise<void> {
  await http.delete("/profile/avatar");
}
