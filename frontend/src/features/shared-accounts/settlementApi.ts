import { z } from "zod";

import { http } from "@/lib/api/http";

const MAX_PAGE_SIZE = 100;

/** Mirrors `SettlementPaymentResource`. Only a PayPal.me link is ever rendered as a link target. */
const settlementPaymentSchema = z.object({
  id: z.number(),
  from_user_id: z.number(),
  to_user_id: z.number(),
  amount_cents: z.number(),
  paid_at: z.string().nullable(),
  confirmed_at: z.string().nullable(),
  paypal_me_url: z.string().startsWith("https://paypal.me/").nullable(),
});

export type SettlementPayment = z.infer<typeof settlementPaymentSchema>;

const paymentListSchema = z.object({ data: z.array(settlementPaymentSchema) });
const paymentSchema = z.object({ data: settlementPaymentSchema });

/** Unconfirmed settlement payments. A new settlement needs all of them confirmed, so one page holds them all. */
export async function listOpenSettlementPayments(
  accountId: number,
): Promise<readonly SettlementPayment[]> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(accountId)}/settlement-payments`,
    { params: { per_page: MAX_PAGE_SIZE } },
  );

  return paymentListSchema.parse(response.data).data;
}

/** Calculates the minimal transfers over the current balances (GEM-06). The API answers 422 when it cannot. */
export async function triggerSettlement(
  accountId: number,
): Promise<readonly SettlementPayment[]> {
  const response = await http.post<unknown>(
    `/shared-accounts/${String(accountId)}/settlements`,
  );

  return paymentListSchema.parse(response.data).data;
}

/** The payer says the money is sent. */
export async function markPaymentPaid(
  paymentId: number,
): Promise<SettlementPayment> {
  const response = await http.post<unknown>(
    `/settlement-payments/${String(paymentId)}/paid`,
  );

  return paymentSchema.parse(response.data).data;
}

/** The recipient confirms the receipt. Only possible after the payer marked it as paid. */
export async function confirmPayment(
  paymentId: number,
): Promise<SettlementPayment> {
  const response = await http.post<unknown>(
    `/settlement-payments/${String(paymentId)}/confirm`,
  );

  return paymentSchema.parse(response.data).data;
}
