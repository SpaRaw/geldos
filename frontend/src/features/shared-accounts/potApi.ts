import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

/** Mirrors `SharedPotResource`. An inactive pot reads as balance 0. */
const potSchema = z.object({
  active: z.boolean(),
  balance_cents: z.number(),
});

const itemSchema = z.object({ data: potSchema });

export type Pot = z.infer<typeof potSchema>;

function potUrl(sharedAccountId: number): string {
  return `/shared-accounts/${String(sharedAccountId)}/pot`;
}

export async function fetchPot(sharedAccountId: number): Promise<Pot> {
  const response = await http.get<unknown>(potUrl(sharedAccountId));

  return itemSchema.parse(response.data).data;
}

/** A start balance of 0 stays out of the request: the API defaults to it. */
export async function activatePot(
  sharedAccountId: number,
  openingBalanceCents: number,
): Promise<Pot> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>(
    potUrl(sharedAccountId),
    openingBalanceCents === 0
      ? {}
      : { opening_balance_cents: openingBalanceCents },
  );

  return itemSchema.parse(response.data).data;
}

export async function deactivatePot(sharedAccountId: number): Promise<void> {
  await ensureCsrfCookie();
  await http.delete(potUrl(sharedAccountId));
}
