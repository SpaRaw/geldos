/** An own private account, as far as the card match needs it. */
export interface CardAccount {
  readonly id: number;
  readonly card_digits: readonly string[];
  readonly archived_at: string | null;
}

/** The pot of an own shared account, as far as the card match needs it. */
export interface CardPot {
  readonly sharedAccountId: number;
  readonly active: boolean;
  readonly card_digits: readonly string[];
}

/** `id` is the private account, or the shared account whose pot it is. */
export interface CardMatch {
  readonly kind: "account" | "pot";
  readonly id: number;
}

/**
 * OCR-07: which own account or pot a scanned card belongs to, on the device. No hit or several hits give `null`, so
 * nothing is preselected. Archived accounts and inactive pots never match.
 */
export function matchCard(
  digits: string | null,
  accounts: readonly CardAccount[],
  pots: readonly CardPot[],
): CardMatch | null {
  if (digits === null) {
    return null;
  }

  const hits: CardMatch[] = [
    ...accounts
      .filter(
        (account) =>
          account.archived_at === null && account.card_digits.includes(digits),
      )
      .map((account) => ({ kind: "account" as const, id: account.id })),
    ...pots
      .filter((pot) => pot.active && pot.card_digits.includes(digits))
      .map((pot) => ({ kind: "pot" as const, id: pot.sharedAccountId })),
  ];

  return hits.length === 1 ? (hits[0] ?? null) : null;
}
