import { expect, type APIRequestContext } from "@playwright/test";
import { z } from "zod";

import { csrfHeaders, password, type Credentials } from "./session.ts";

const idSchema = z.object({ data: z.object({ id: z.number() }) });
/** The friend link is `<origin>/f/<token>`. */
const linkSchema = z.object({ url: z.string() });
const userSchema = z.object({ id: z.number() });

/** A request context (cookies of one user) and the origin the app is served from. */
export interface Api {
  readonly request: APIRequestContext;
  readonly origin: string;
}

async function bodyOf(
  path: string,
  response: Awaited<ReturnType<APIRequestContext["get"]>>,
): Promise<unknown> {
  const text = await response.text();
  expect(response.ok(), `${path}: ${text}`).toBe(true);
  const body: unknown = text === "" ? null : JSON.parse(text);

  return body;
}

/** Sanctum treats a request as part of the SPA session only when it names the app as origin. */
async function get(api: Api, path: string): Promise<unknown> {
  const response = await api.request.get(path, {
    headers: {
      Accept: "application/json",
      Origin: api.origin,
      Referer: `${api.origin}/`,
    },
  });

  return bodyOf(path, response);
}

async function post(
  api: Api,
  path: string,
  data?: Record<string, unknown>,
): Promise<unknown> {
  const response = await api.request.post(path, {
    headers: await csrfHeaders(api.request, api.origin),
    ...(data === undefined ? {} : { data }),
  });

  return bodyOf(path, response);
}

/** Signs a request context in as `user` through the API (cookies stay in the context). */
export async function signIn(api: Api, user: Credentials): Promise<void> {
  await post(api, "/api/v1/auth/login", { email: user.email, password });
}

/**
 * Makes the signed-in `visitor` a friend of the signed-in `owner` (friend link, request, accept) and creates a
 * shared account of the two. Returns its id. Everything goes through the API, so the test starts on the group screen.
 */
export async function createGroupOfTwo(
  owner: Api,
  visitor: Api,
  name: string,
): Promise<number> {
  const { url } = linkSchema.parse(await get(owner, "/api/v1/friend-link"));
  const token = new URL(url).pathname.split("/").at(-1);

  const requested = await post(visitor, "/api/v1/friend-requests", { token });
  const friendship = idSchema.parse(requested).data.id;
  await post(owner, `/api/v1/friend-requests/${String(friendship)}/accept`);

  const me = userSchema.parse(await get(visitor, "/api/v1/user"));
  const created = await post(owner, "/api/v1/shared-accounts", {
    name,
    member_ids: [me.id],
  });

  return idSchema.parse(created).data.id;
}
