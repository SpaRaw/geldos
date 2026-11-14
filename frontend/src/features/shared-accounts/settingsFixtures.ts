import { noBank } from "@/features/shared-accounts/groupFixtures";

export const anna = { id: 1, username: "anna", target_account_id: null };
export const ben = { id: 2, username: "ben" };
export const cleo = { id: 3, username: "cleo" };

/** A group the signed-in anna belongs to, as `GET /shared-accounts/10` sends it. */
export function group(overrides: Record<string, unknown> = {}): unknown {
  return {
    id: 10,
    name: "Urlaub",
    settlement_mode: "manual",
    ...noBank,
    members: [anna, ben],
    ...overrides,
  };
}
