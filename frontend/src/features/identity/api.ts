import { isAxiosError } from "axios";
import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

const UNAUTHORIZED = 401;

export const userSchema = z.object({
  id: z.number(),
  username: z.string(),
  email: z.string(),
  email_verified_at: z.string().nullable(),
});

export type CurrentUser = z.infer<typeof userSchema>;

export interface LoginInput {
  readonly email: string;
  readonly password: string;
  readonly remember: boolean;
}

export interface RegisterInput {
  readonly username: string;
  readonly email: string;
  readonly password: string;
  readonly password_confirmation: string;
}

/** `two_factor`: the password was right but a second factor is needed (handled by a later ticket). */
export type LoginOutcome = "authenticated" | "two_factor";

const twoFactorBodySchema = z.object({ two_factor: z.string() });

/** The signed-in user, or `null` when there is no session (401). */
export async function fetchCurrentUser(): Promise<CurrentUser | null> {
  try {
    const response = await http.get<unknown>("/user");

    return userSchema.parse(response.data);
  } catch (error) {
    if (isAxiosError(error) && error.response?.status === UNAUTHORIZED) {
      return null;
    }

    throw error;
  }
}

export async function login(input: LoginInput): Promise<LoginOutcome> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/auth/login", input);

  return twoFactorBodySchema.safeParse(response.data).success
    ? "two_factor"
    : "authenticated";
}

export async function register(input: RegisterInput): Promise<CurrentUser> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/auth/register", input);

  return userSchema.parse(response.data);
}

export async function logout(): Promise<void> {
  await http.post("/auth/logout");
}

export async function forgotPassword(email: string): Promise<void> {
  await ensureCsrfCookie();
  await http.post("/auth/forgot-password", { email });
}

export interface ResetPasswordInput {
  readonly token: string;
  readonly email: string;
  readonly password: string;
  readonly password_confirmation: string;
}

export async function resetPassword(input: ResetPasswordInput): Promise<void> {
  await ensureCsrfCookie();
  await http.post("/auth/reset-password", input);
}

export async function resendVerification(): Promise<void> {
  await http.post("/auth/verification-notification");
}
