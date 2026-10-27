/** Notification type keys the backend stores, mapped to their i18n message key. */
export const messageKeys = {
  friend_request: "notifications.types.friend_request",
  shared_account_invite: "notifications.types.shared_account_invite",
  shared_transaction_created: "notifications.types.shared_transaction_created",
  settlement_calculated: "notifications.types.settlement_calculated",
  payment_marked_paid: "notifications.types.payment_marked_paid",
  payment_confirmed: "notifications.types.payment_confirmed",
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
