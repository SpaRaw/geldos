import { expect, type APIRequestContext } from "@playwright/test";
import { z } from "zod";

import { csrfHeaders } from "./session.ts";
import { api } from "./origins.ts";

const accountsSchema = z.object({
  data: z.array(z.object({ id: z.number(), is_main: z.boolean() })),
});

/** The id of the signed-in user's main account (every user gets one on registration), read through the API. */
export async function mainAccountId(
  request: APIRequestContext,
  origin: string,
): Promise<number> {
  const response = await request.get(api("/api/v1/accounts"), {
    headers: await csrfHeaders(request, origin),
  });
  expect(response.ok()).toBe(true);

  const main = accountsSchema
    .parse(await response.json())
    .data.find((account) => account.is_main);
  if (main === undefined) {
    throw new Error("The user has no main account");
  }

  return main.id;
}
