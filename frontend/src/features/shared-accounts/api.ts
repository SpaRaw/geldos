import { z } from "zod";

import {
  SPLIT_MODES,
  type SplitMode,
} from "@/features/shared-accounts/splitMath";
import { ensureCsrfCookie, http } from "@/lib/api/http";

const memberSchema = z.object({
  id: z.number(),
  username: z.string(),
  /** Only present on the signed-in user's own membership. */
  target_account_id: z.number().nullable().optional(),
});

const groupCardSchema = z.object({
  id: z.number(),
  digits: z.string(),
  holder: z.object({ id: z.number(), name: z.string() }),
});

export const sharedAccountSchema = z.object({
  id: z.number(),
  name: z.string(),
  settlement_mode: z.string(),
  has_bank_account: z.boolean(),
  /** Balance of the group's bank account in cents; 0 without one. */
  bank_balance_cents: z.number(),
  members: z.array(memberSchema),
  /** Card endings of the group's bank account (GEM-24), ordered by digits; empty without a bank account. */
  cards: z.array(groupCardSchema).default([]),
});

export type GroupCard = z.infer<typeof groupCardSchema>;
export type SharedAccount = z.infer<typeof sharedAccountSchema>;
export type Member = z.infer<typeof memberSchema>;

const listSchema = z.object({ data: z.array(sharedAccountSchema) });
const oneSchema = z.object({ data: sharedAccountSchema });
const friendsSchema = z.object({ data: z.array(memberSchema) });

export interface CreateSharedAccountInput {
  readonly name: string;
  readonly has_bank_account: boolean;
  readonly member_ids: readonly number[];
}

const MAX_PAGE_SIZE = 100;

export async function listSharedAccounts(): Promise<readonly SharedAccount[]> {
  const response = await http.get<unknown>("/shared-accounts", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return listSchema.parse(response.data).data;
}

export async function fetchSharedAccount(id: number): Promise<SharedAccount> {
  const response = await http.get<unknown>(`/shared-accounts/${String(id)}`);

  return oneSchema.parse(response.data).data;
}

export async function createSharedAccount(
  input: CreateSharedAccountInput,
): Promise<SharedAccount> {
  const response = await http.post<unknown>("/shared-accounts", input);

  return oneSchema.parse(response.data).data;
}

export interface UpdateSharedAccountInput {
  readonly name: string;
  readonly settlement_mode: "manual" | "automatic";
  readonly has_bank_account: boolean;
}

export async function updateSharedAccount(
  id: number,
  input: UpdateSharedAccountInput,
): Promise<SharedAccount> {
  const response = await http.patch<unknown>(
    `/shared-accounts/${String(id)}`,
    input,
  );

  return oneSchema.parse(response.data).data;
}

export interface GroupCardInput {
  readonly digits: string;
  readonly holder_id: number;
}

/** Replaces the whole set of group cards; `[]` clears it. */
export async function replaceGroupCards(
  id: number,
  cards: readonly GroupCardInput[],
): Promise<SharedAccount> {
  const response = await http.put<unknown>(
    `/shared-accounts/${String(id)}/cards`,
    { cards },
  );

  return oneSchema.parse(response.data).data;
}

export async function inviteSharedAccountMember(
  id: number,
  userId: number,
): Promise<SharedAccount> {
  const response = await http.post<unknown>(
    `/shared-accounts/${String(id)}/members`,
    { user_id: userId },
  );

  return oneSchema.parse(response.data).data;
}

/** `null` resets the target to the main account. */
export async function setTargetAccount(
  id: number,
  targetAccountId: number | null,
): Promise<Member> {
  const response = await http.patch<unknown>(
    `/shared-accounts/${String(id)}/membership`,
    { target_account_id: targetAccountId },
  );

  return z.object({ data: memberSchema }).parse(response.data).data;
}

export async function leaveSharedAccount(id: number): Promise<void> {
  await http.delete(`/shared-accounts/${String(id)}/membership`);
}

/** The user's friends: the only people who can be invited to a shared account. */
export async function listInvitableFriends(): Promise<readonly Member[]> {
  const response = await http.get<unknown>("/friends", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return friendsSchema.parse(response.data).data;
}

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

const paymentMethodSchema = z.enum([
  "cash",
  "private_transfer",
  "private_card",
]);

export type SharedPaymentMethod = z.infer<typeof paymentMethodSchema>;

const paymentOptionsSchema = z.object({
  private_cards: z.array(
    z.object({
      id: z.number(),
      digits: z.string(),
      owner: z.object({ id: z.number(), name: z.string() }),
    }),
  ),
  /** My latest booking's method in this group (TRA-07); the default of the next one. */
  last_used: z
    .object({
      payment_method: paymentMethodSchema,
      card_id: z.number().nullable(),
    })
    .nullable(),
});

export type PaymentOptions = z.infer<typeof paymentOptionsSchema>;
export type PrivateCard = PaymentOptions["private_cards"][number];

export async function fetchPaymentOptions(
  accountId: number,
): Promise<PaymentOptions> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(accountId)}/payment-methods`,
  );

  return z.object({ data: paymentOptionsSchema }).parse(response.data).data;
}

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
