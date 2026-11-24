import { z } from "zod";

import { http } from "@/lib/api/http";

const balancesSchema = z.object({
  members: z.array(z.object({ user_id: z.number(), net_cents: z.number() })),
  debts: z.array(
    z.object({
      from_user_id: z.number(),
      to_user_id: z.number(),
      cents: z.number(),
    }),
  ),
  /** Entries whose payer is still open. They are not part of the nets until claimed (GEM-11). */
  open_entry_count: z.number(),
});

export type Balances = z.infer<typeof balancesSchema>;

export async function fetchBalances(id: number): Promise<Balances> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(id)}/balances`,
  );

  // `SharedAccountBalancesResource` is a JsonResource, so the API wraps it in `data` like every other resource.
  return z.object({ data: balancesSchema }).parse(response.data).data;
}
