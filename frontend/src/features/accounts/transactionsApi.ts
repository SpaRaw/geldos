import { z } from "zod";

import { http } from "@/lib/api/http";

/** Mirrors `AccountTransactionResource`. */
const transactionSchema = z.object({
  id: z.number(),
  account_id: z.number(),
  counter_account_id: z.number().nullable(),
  type: z.enum(["income", "expense", "transfer"]),
  amount_cents: z.number(),
  booked_on: z.string(),
  description: z.string().nullable(),
  category: z.object({ id: z.number(), name: z.string() }).nullable(),
  direction: z.enum(["in", "out"]),
});

const pageSchema = z.object({
  data: z.array(transactionSchema),
  meta: z.object({ next_cursor: z.string().nullable() }),
});

const categoriesSchema = z.object({
  data: z.array(z.object({ id: z.number(), name: z.string() })),
});

export type AccountTransaction = z.infer<typeof transactionSchema>;
export type AccountTransactionPage = z.infer<typeof pageSchema>;
export type CategoryOption = z.infer<typeof categoriesSchema>["data"][number];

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

export async function fetchCategories(): Promise<CategoryOption[]> {
  const response = await http.get<unknown>("/categories");

  return categoriesSchema.parse(response.data).data;
}
