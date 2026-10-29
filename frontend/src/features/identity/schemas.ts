import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n } from "@/i18n";

const MIN_USERNAME = 3;
const MAX_USERNAME = 30;
const MAX_EMAIL = 255;
const MIN_PASSWORD = 10;
const MAX_PASSWORD = 255;

// Lenient on purpose: the server is the authority and accepts unicode addresses.
const emailShape = /^[^\s@]+@[^\s@]+$/u;
const usernameShape = /^[A-Za-z0-9_.-]+$/u;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

function emailSchema(): z.ZodString {
  return z
    .string()
    .trim()
    .min(1, message("identity.validation.emailRequired"))
    .max(MAX_EMAIL, message("identity.validation.emailTooLong"))
    .regex(emailShape, message("identity.validation.emailInvalid"));
}

function passwordSchema(): z.ZodString {
  return z
    .string()
    .min(1, message("identity.validation.passwordRequired"))
    .max(MAX_PASSWORD, message("identity.validation.passwordTooLong"));
}

/** Mirrors `LoginRequest`. */
export const loginSchema = z.object({
  email: emailSchema(),
  password: passwordSchema(),
  remember: z.boolean(),
});

/** Mirrors `TotpCodeRequest`: exactly six digits. */
export const twoFactorCodeSchema = z.object({
  code: z
    .string()
    .trim()
    .regex(/^\d{6}$/u, message("identity.validation.codeInvalid")),
});

/** Mirrors `RegisterRequest` (uniqueness is checked by the server). */
export const registerSchema = z
  .object({
    username: z
      .string()
      .min(1, message("identity.validation.usernameRequired"))
      .min(MIN_USERNAME, message("identity.validation.usernameTooShort"))
      .max(MAX_USERNAME, message("identity.validation.usernameTooLong"))
      .regex(usernameShape, message("identity.validation.usernameInvalid")),
    email: emailSchema(),
    password: passwordSchema().min(
      MIN_PASSWORD,
      message("identity.validation.passwordTooShort"),
    ),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    ...message("identity.validation.passwordMismatch"),
  });

/** Mirrors `ForgotPasswordRequest`. */
export const forgotPasswordSchema = z.object({ email: emailSchema() });

/** Mirrors `ResetPasswordRequest`; token and email come from the link, not from the form. */
export const resetPasswordSchema = z
  .object({
    password: passwordSchema().min(
      MIN_PASSWORD,
      message("identity.validation.passwordTooShort"),
    ),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    ...message("identity.validation.passwordMismatch"),
  });

export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>;
export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>;
export type TwoFactorCodeValues = z.infer<typeof twoFactorCodeSchema>;
export type LoginValues = z.infer<typeof loginSchema>;
export type RegisterValues = z.infer<typeof registerSchema>;
