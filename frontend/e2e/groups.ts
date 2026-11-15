import type { APIRequestContext } from "@playwright/test";
import { z } from "zod";

import { csrfHeaders, type Credentials } from "./session.ts";
import { api } from "./origins.ts";

const friendsSchema = z.object({
  data: z.array(z.object({ id: z.number(), username: z.string() })),
});
const groupSchema = z.object({ data: z.object({ id: z.number() }) });

interface GroupOfTwo {
  /** Request context signed in as the owner (for example `page.context().request`). */
  readonly owner: APIRequestContext;
  readonly origin: string;
  readonly name: string;
  /** Already a friend of the owner. */
  readonly friend: Credentials;
  /** Group with a shared bank account (GEM-23). Defaults to none. */
  readonly hasBankAccount?: boolean;
}

/** Creates a shared account of the signed-in owner and their friend through the API. Returns its id. */
export async function createGroup({
  owner,
  origin,
  name,
  friend,
  hasBankAccount = false,
}: GroupOfTwo): Promise<number> {
  const friends = await owner.get(api("/api/v1/friends"), {
    headers: await csrfHeaders(owner, origin),
  });
  if (!friends.ok()) {
    throw new Error(`Listing friends failed: ${String(friends.status())}`);
  }
  const member = friendsSchema
    .parse(await friends.json())
    .data.find((candidate) => candidate.username === friend.username);
  if (member === undefined) {
    throw new Error(`${friend.username} is not a friend of the owner`);
  }

  const created = await owner.post(api("/api/v1/shared-accounts"), {
    headers: await csrfHeaders(owner, origin),
    data: { name, member_ids: [member.id], has_bank_account: hasBankAccount },
  });
  if (!created.ok()) {
    throw new Error(`Creating the group failed: ${String(created.status())}`);
  }

  return groupSchema.parse(await created.json()).data.id;
}
