import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import { recurringKey } from "@/features/accounts/recurringQueries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import { dashboardKey } from "@/features/ledger/queries";
import {
  activatePot,
  createPotMovement,
  createPotMovementRule,
  deactivatePot,
  fetchPot,
  type Pot,
  type PotMovementInput,
  type PotMovementRuleInput,
} from "@/features/shared-accounts/potApi";

export function potKey(sharedAccountId: number): readonly unknown[] {
  return ["shared-accounts", "pot", sharedAccountId];
}

export function usePot(sharedAccountId: number): UseQueryResult<Pot> {
  return useQuery({
    queryKey: potKey(sharedAccountId),
    queryFn: async () => fetchPot(sharedAccountId),
  });
}

export function useActivatePot(
  sharedAccountId: number,
): UseMutationResult<Pot, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (openingBalanceCents: number) =>
      activatePot(sharedAccountId, openingBalanceCents),
    onSuccess: (pot) => {
      queryClient.setQueryData(potKey(sharedAccountId), pot);
    },
  });
}

export function useDeactivatePot(
  sharedAccountId: number,
): UseMutationResult<void, Error, void> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => deactivatePot(sharedAccountId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: potKey(sharedAccountId),
      });
    },
  });
}

/** A movement changes the pot and a private account at once (VER-07). */
export function useCreatePotMovement(
  sharedAccountId: number,
): UseMutationResult<void, Error, PotMovementInput> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: PotMovementInput) =>
      createPotMovement(sharedAccountId, input),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["shared-accounts"] }),
        queryClient.invalidateQueries({ queryKey: accountsKey }),
        queryClient.invalidateQueries({ queryKey: accountTransactionsKey }),
        queryClient.invalidateQueries({ queryKey: dashboardKey }),
      ]);
    },
  });
}

/** A rule books later, so only the list of rules and the pot's switch-off guard change now. */
export function useCreatePotMovementRule(
  sharedAccountId: number,
): UseMutationResult<void, Error, PotMovementRuleInput> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: PotMovementRuleInput) =>
      createPotMovementRule(sharedAccountId, input),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: recurringKey });
    },
  });
}
