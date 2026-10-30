import { isAxiosError } from "axios";
import { z } from "zod";

import { http } from "@/lib/api/http";

const userSchema = z.object({ id: z.number(), username: z.string() });

const requestSchema = z.object({
  id: z.number(),
  status: z.string(),
  user: userSchema,
});

const friendsSchema = z.object({ data: z.array(userSchema) });
const requestsSchema = z.object({
  data: z.object({
    incoming: z.array(requestSchema),
    outgoing: z.array(requestSchema),
  }),
});
const previewSchema = z.object({ user: userSchema });
const sentSchema = z.object({ data: requestSchema });
const qrRejectedSchema = z.object({
  errors: z.object({ c: z.array(z.string()) }),
});
const tokenRejectedSchema = z.object({
  errors: z.object({ token: z.array(z.string()) }),
});

export type FriendUser = z.infer<typeof userSchema>;
export type FriendRequest = z.infer<typeof requestSchema>;

export interface FriendRequests {
  readonly incoming: readonly FriendRequest[];
  readonly outgoing: readonly FriendRequest[];
}

/** A QR scan carries the expiry `e` and the signed code `c` next to the token. */
export interface QrProof {
  readonly e: number;
  readonly c: string;
}

const MAX_PAGE_SIZE = 100;
const UNPROCESSABLE = 422;

export async function listFriends(): Promise<readonly FriendUser[]> {
  const response = await http.get<unknown>("/friends", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return friendsSchema.parse(response.data).data;
}

export async function listFriendRequests(): Promise<FriendRequests> {
  const response = await http.get<unknown>("/friend-requests", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return requestsSchema.parse(response.data).data;
}

export async function acceptFriendRequest(id: number): Promise<void> {
  await http.post(`/friend-requests/${String(id)}/accept`);
}

export async function declineFriendRequest(id: number): Promise<void> {
  await http.post(`/friend-requests/${String(id)}/decline`);
}

export async function removeFriend(id: number): Promise<void> {
  await http.delete(`/friends/${String(id)}`);
}

/** Who owns the friend link. Rejects with a 404 when the link is invalid. */
export async function previewFriendLink(token: string): Promise<FriendUser> {
  const response = await http.get<unknown>(
    `/friend-link/${encodeURIComponent(token)}`,
  );

  return previewSchema.parse(response.data).user;
}

export async function sendFriendRequest(token: string): Promise<FriendRequest> {
  const response = await http.post<unknown>("/friend-requests", { token });

  return sentSchema.parse(response.data).data;
}

/** Redeems a scanned QR code. Opens a pending request, the link owner still confirms. */
export async function redeemFriendQr(
  token: string,
  proof: QrProof,
): Promise<FriendRequest> {
  const response = await http.post<unknown>("/friendships/qr", {
    token,
    ...proof,
  });

  return sentSchema.parse(response.data).data;
}

/** True when the server rejected the QR code (invalid or expired): the caller falls back to a plain request. */
export function isQrRejected(error: unknown): boolean {
  return (
    isAxiosError(error) &&
    error.response?.status === UNPROCESSABLE &&
    qrRejectedSchema.safeParse(error.response.data).success
  );
}

/** The server's message when the request itself was refused (own link, already friends, already pending). */
export function tokenRejection(error: unknown): string | null {
  if (!isAxiosError(error) || error.response?.status !== UNPROCESSABLE) {
    return null;
  }

  const parsed = tokenRejectedSchema.safeParse(error.response.data);

  return parsed.success ? (parsed.data.errors.token[0] ?? null) : null;
}

const qrLinkSchema = z.object({ url: z.string(), expires_at: z.string() });
const friendLinkSchema = z.object({ token: z.string(), url: z.string() });

/** The signed, short-lived link a QR code carries. */
export interface FriendQr {
  readonly url: string;
  /** When the signed code stops working, as epoch milliseconds. */
  readonly expiresAt: number;
}

export async function getFriendQr(): Promise<FriendQr> {
  const response = await http.get<unknown>("/friend-link/qr");
  const parsed = qrLinkSchema.parse(response.data);

  return { url: parsed.url, expiresAt: Date.parse(parsed.expires_at) };
}

/** The plain, shareable friend link (no signed code). */
export async function getFriendLink(): Promise<string> {
  const response = await http.get<unknown>("/friend-link");

  return friendLinkSchema.parse(response.data).url;
}

/** Issues a new token. The old link and QR stop working. */
export async function regenerateFriendLink(): Promise<string> {
  const response = await http.post<unknown>("/friend-link/regenerate");

  return friendLinkSchema.parse(response.data).url;
}

/** True when the preview/request says the link does not exist (404). */
export function isLinkMissing(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 404;
}
