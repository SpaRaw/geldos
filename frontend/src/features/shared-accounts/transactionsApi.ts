import { z } from "zod";

import {
  paymentMethodSchema,
  type SharedPaymentMethod,
} from "@/features/shared-accounts/paymentOptionsApi";
import {
  SPLIT_MODES,
  type SplitMode,
} from "@/features/shared-accounts/splitMath";
import { ensureCsrfCookie, http } from "@/lib/api/http";

const splitModeSchema = z.enum(SPLIT_MODES);

/** Mirrors `SharedTransactionResource`. */
const sharedTransactionSchema = z.object({
  id: z.number(),
  amount_cents: z.number(),
  type: z.enum(["expense", "income"]),
  booked_on: z.string(),
  description: z.string().nullable(),
  category: z.object({ id: z.number(), name: z.string() }),
  /** `null` while the payer is open: nobody has claimed the expense yet (GEM-10). */
  paid_by: z.number().nullable(),
  payment_method: paymentMethodSchema,
  /** Card ending of a private card payment (TRA-07). */
  card_digits: z.string().nullable(),
  card_holder: z
    .object({ id: z.number(), name: z.string() })
    .nullable()
    .default(null),
  card_group: z.string().nullable().default(null),
  /** A member claimed the open entry; the payer is then fixed and the claimer edits it (GEM-12, GEM-13). */
  claimed: z.boolean(),
  created_by: z.number(),
  split: z.object({
    mode: splitModeSchema,
    shares: z.array(
      z.object({
        user_id: z.number(),
        share_cents: z.number(),
        /** Cents (absolute) or basis points (percent) as typed; `null` for an equal split. */
        input_value: z.number().nullable(),
      }),
    ),
  }),
  /** The server's verdict: only the member who booked (or claimed) the entry may change or delete it. */
  can_edit: z.boolean(),
  /** Every member may claim an entry whose payer is open. */
  can_claim: z.boolean(),
  /** Only the claimer gives a claim back. */
  can_release: z.boolean(),
});

const transactionPageSchema = z.object({
  data: z.array(sharedTransactionSchema),
  meta: z.object({ current_page: z.number(), last_page: z.number() }),
});

export type SharedTransaction = z.infer<typeof sharedTransactionSchema>;
export type SharedTransactionPage = z.infer<typeof transactionPageSchema>;

export async function fetchSharedTransactions(
  id: number,
  page: number,
): Promise<SharedTransactionPage> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(id)}/transactions`,
    { params: { page } },
  );

  return transactionPageSchema.parse(response.data);
}

/** Body of `POST`/`PATCH .../transactions`. A percent value is a decimal text (`"33.33"`), an absolute one is cents. */
export type SharedTransactionInput = SharedTransactionValues &
  PayerInput &
  PaymentInput;

/** Body of `POST .../transactions`: OCR-07 may name the account of the scanned card for the mirror (VER-05). */
export type NewSharedTransactionInput = SharedTransactionInput & {
  readonly mirror_account_id?: number;
};

interface SharedTransactionValues {
  readonly type: "expense" | "income";
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description: string | null;
  readonly category_id: number;
  readonly split: {
    readonly mode: SplitMode;
    readonly participants: readonly {
      readonly user_id: number;
      readonly value?: number | string;
    }[];
  };
}

/** A member paid, or the payer is open (`paid_by: null`, an expense only). */
export interface PayerInput {
  readonly paid_by: number | null;
}

/** TRA-07: how it was paid. A private card needs `card_id` and fixes the payer to its owner. */
export interface PaymentInput {
  readonly payment_method?: SharedPaymentMethod;
  readonly card_id?: number;
}

/** Body of `POST .../recurring-transactions`: a rule books on its schedule, so it has a start and no booking date (TRA-05). */
export type SharedRecurringInput = Omit<SharedTransactionValues, "booked_on"> &
  PayerInput &
  PaymentInput & {
    readonly interval: "monthly" | "yearly";
    readonly start_on: string;
    readonly end_on?: string;
  };

const oneTransactionSchema = z.object({ data: sharedTransactionSchema });

export async function createSharedTransaction(
  accountId: number,
  input: NewSharedTransactionInput,
): Promise<SharedTransaction> {
  const response = await http.post<unknown>(
    `/shared-accounts/${String(accountId)}/transactions`,
    input,
  );

  return oneTransactionSchema.parse(response.data).data;
}

export async function createSharedRecurring(
  accountId: number,
  input: SharedRecurringInput,
): Promise<void> {
  await ensureCsrfCookie();
  await http.post(
    `/shared-accounts/${String(accountId)}/recurring-transactions`,
    input,
  );
}

export async function updateSharedTransaction(
  accountId: number,
  id: number,
  input: SharedTransactionInput,
): Promise<SharedTransaction> {
  const response = await http.patch<unknown>(
    `/shared-accounts/${String(accountId)}/transactions/${String(id)}`,
    input,
  );

  return oneTransactionSchema.parse(response.data).data;
}

export async function deleteSharedTransaction(
  accountId: number,
  id: number,
): Promise<void> {
  await http.delete(
    `/shared-accounts/${String(accountId)}/transactions/${String(id)}`,
  );
}

/** GEM-12: "I paid": the signed-in member becomes the payer of an open entry. */
export async function claimSharedTransaction(
  accountId: number,
  id: number,
): Promise<SharedTransaction> {
  const response = await http.post<unknown>(
    `/shared-accounts/${String(accountId)}/transactions/${String(id)}/claim`,
  );

  return oneTransactionSchema.parse(response.data).data;
}

/** GEM-12: the claimer gives the claim back, so the payer is open again. */
export async function releaseSharedTransactionClaim(
  accountId: number,
  id: number,
): Promise<SharedTransaction> {
  const response = await http.delete<unknown>(
    `/shared-accounts/${String(accountId)}/transactions/${String(id)}/claim`,
  );

  return oneTransactionSchema.parse(response.data).data;
}
