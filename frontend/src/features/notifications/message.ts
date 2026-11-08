/** Notification type keys the backend stores, mapped to their i18n message key. */
export const messageKeys = {
  friend_request: "notifications.types.friend_request",
  shared_account_invite: "notifications.types.shared_account_invite",
  transaction_added: "notifications.types.transaction_added",
  transaction_open: "notifications.types.transaction_open",
  transaction_claimed: "notifications.types.transaction_claimed",
  claim_released: "notifications.types.claim_released",
  settlement_calculated: "notifications.types.settlement_calculated",
  payment_marked_paid: "notifications.types.payment_marked_paid",
  payment_confirmed: "notifications.types.payment_confirmed",
  pot_contribution: "notifications.types.pot_contribution",
  pot_payout: "notifications.types.pot_payout",
} as const;

type KnownType = keyof typeof messageKeys;

function isKnown(type: string): type is KnownType {
  return Object.hasOwn(messageKeys, type);
}

/** i18n key for a stored type; unknown or missing types get the generic text. */
export function messageKeyFor(
  type: string | null,
): (typeof messageKeys)[KnownType] | "notifications.types.unknown" {
  return type !== null && isKnown(type)
    ? messageKeys[type]
    : "notifications.types.unknown";
}
