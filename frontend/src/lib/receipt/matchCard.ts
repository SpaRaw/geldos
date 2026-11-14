/** An own private account, as far as the card match needs it. */
export interface CardAccount {
  readonly id: number;
  readonly card_digits: readonly string[];
  readonly archived_at: string | null;
}

/** The private account a scanned card belongs to. */
export interface CardMatch {
  readonly kind: "account";
  readonly id: number;
}

/**
 * OCR-07: which own account a scanned card belongs to, on the device. No hit or several hits give `null`, so
 * nothing is preselected. Archived accounts never match.
 */
export function matchCard(
  digits: string | null,
  accounts: readonly CardAccount[],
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
  ];

  return hits.length === 1 ? (hits[0] ?? null) : null;
}
