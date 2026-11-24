import { z } from "zod";

import { http } from "@/lib/api/http";

export const paymentMethodSchema = z.enum([
  "cash",
  "private_transfer",
  "private_card",
  "shared_transfer",
  "group_card",
  "foreign_group_card",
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
