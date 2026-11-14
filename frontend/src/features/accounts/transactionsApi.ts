import { z } from "zod";

import { http } from "@/lib/api/http";

/** Mirrors `AccountTransactionResource`. */
const transactionSchema = z.object({
  id: z.number(),
  account_id: z.number(),
  counter_account_id: z.number().nullable(),
  /** Set on the mirror of a shared-account entry (VER-06). */
  shared_account_id: z.number().nullable(),
  type: z.enum(["income", "expense", "transfer"]),
  amount_cents: z.number(),
  booked_on: z.string(),
  description: z.string().nullable(),
  /** `null` on a shared-account mirror; on an own booking `null` counts as cash. */
  payment_method: z.enum(["cash", "transfer", "card"]).nullable(),
  card_digits: z.string().nullable(),
  category: z.object({ id: z.number(), name: z.string() }).nullable(),
  /** The server decides: only the creator may edit, and never a shared-account mirror. */
  can_edit: z.boolean(),
  /** Set on the private row of a pot contribution or payout (VER-07). */
  shared_pot_movement_id: z.number().nullable(),
  is_refund: z.boolean(),
  direction: z.enum(["in", "out"]),
});

const pageSchema = z.object({
  data: z.array(transactionSchema),
  meta: z.object({ next_cursor: z.string().nullable() }),
});

export type AccountTransaction = z.infer<typeof transactionSchema>;
export type AccountTransactionPage = z.infer<typeof pageSchema>;

/** `from` and `to` are `Y-m-d`; `categoryId` is `null` for all categories. */
export interface TransactionFilters {
  readonly from: string;
  readonly to: string;
  readonly categoryId: number | null;
}

export async function fetchAccountTransactions(
  accountId: number,
  filters: TransactionFilters,
  cursor: string | null,
): Promise<AccountTransactionPage> {
  const response = await http.get<unknown>(
    `/accounts/${String(accountId)}/transactions`,
    {
      params: {
        from: filters.from,
        to: filters.to,
        ...(filters.categoryId === null
          ? {}
          : { category_id: filters.categoryId }),
        ...(cursor === null ? {} : { cursor }),
      },
    },
  );

  return pageSchema.parse(response.data);
}
