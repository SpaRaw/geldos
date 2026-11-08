import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

/** Mirrors `SharedPotResource`. An inactive pot reads as balance 0. */
const potSchema = z.object({
  active: z.boolean(),
  balance_cents: z.number(),
  /** GEM-22: card endings of the real shared bank card. Empty while the pot is inactive. */
  card_digits: z.array(z.string()),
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

export type PotMovementKind = "contribution" | "payout";

/** Body of `POST .../pot/movements`. Without a description the private row gets a default one. */
export interface PotMovementInput {
  readonly kind: PotMovementKind;
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description?: string;
  readonly account_id: number;
}

/** Body of `POST .../pot/movement-rules`. A rule books on its schedule, so it has a start and no booking date. */
export type PotMovementRuleInput = Omit<PotMovementInput, "booked_on"> & {
  readonly interval: "monthly" | "yearly";
  readonly start_on: string;
  readonly end_on?: string;
};

export async function createPotMovement(
  sharedAccountId: number,
  input: PotMovementInput,
): Promise<void> {
  await ensureCsrfCookie();
  await http.post(`${potUrl(sharedAccountId)}/movements`, input);
}

export async function createPotMovementRule(
  sharedAccountId: number,
  input: PotMovementRuleInput,
): Promise<void> {
  await ensureCsrfCookie();
  await http.post(`${potUrl(sharedAccountId)}/movement-rules`, input);
}

/** Mirrors `PotMovementResource`. `account_id` is null on other members' movements. */
const potMovementSchema = z.object({
  id: z.number(),
  user_id: z.number(),
  kind: z.enum(["contribution", "payout"]),
  amount_cents: z.number(),
  booked_on: z.string(),
  description: z.string().nullable(),
  account_id: z.number().nullable(),
  can_edit: z.boolean(),
});

const movementListSchema = z.object({ data: z.array(potMovementSchema) });

export type PotMovement = z.infer<typeof potMovementSchema>;

/** Body of `PATCH .../pot/movements/{id}`. The kind stays fixed; a null description clears it. */
export interface PotMovementChange {
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description: string | null;
  readonly account_id?: number;
}

const MAX_PER_PAGE = 100;

/** The newest movements. The API caps the page size; the month view (GEM-19) covers older months. */
export async function fetchPotMovements(
  sharedAccountId: number,
): Promise<PotMovement[]> {
  const response = await http.get<unknown>(
    `${potUrl(sharedAccountId)}/movements`,
    { params: { per_page: MAX_PER_PAGE } },
  );

  return movementListSchema.parse(response.data).data;
}

export async function updatePotMovement(
  sharedAccountId: number,
  id: number,
  input: PotMovementChange,
): Promise<void> {
  await ensureCsrfCookie();
  await http.patch(`${potUrl(sharedAccountId)}/movements/${String(id)}`, input);
}

export async function deletePotMovement(
  sharedAccountId: number,
  id: number,
): Promise<void> {
  await ensureCsrfCookie();
  await http.delete(`${potUrl(sharedAccountId)}/movements/${String(id)}`);
}

const potMonthSchema = z.object({
  data: z.object({
    members: z.array(
      z.object({
        user_id: z.number(),
        contribution_cents: z.number(),
        payout_cents: z.number(),
      }),
    ),
  }),
});

export type PotMonthMember = z.infer<
  typeof potMonthSchema
>["data"]["members"][number];

/** GEM-19: `month` is `YYYY-MM`. */
export async function fetchPotMonth(
  sharedAccountId: number,
  month: string,
): Promise<PotMonthMember[]> {
  const response = await http.get<unknown>(
    `${potUrl(sharedAccountId)}/months/${month}`,
  );

  return potMonthSchema.parse(response.data).data.members;
}

export async function replacePotCardDigits(
  sharedAccountId: number,
  cardDigits: readonly string[],
): Promise<Pot> {
  await ensureCsrfCookie();
  const response = await http.put<unknown>(
    `${potUrl(sharedAccountId)}/card-digits`,
    { card_digits: cardDigits },
  );

  return itemSchema.parse(response.data).data;
}
