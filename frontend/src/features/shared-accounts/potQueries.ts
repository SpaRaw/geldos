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
  deletePotMovement,
  fetchPot,
  fetchPotMonth,
  fetchPotMovements,
  replacePotCardDigits,
  updatePotMovement,
  type Pot,
  type PotMonthMember,
  type PotMovement,
  type PotMovementChange,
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

export function useReplacePotCardDigits(
  sharedAccountId: number,
): UseMutationResult<Pot, Error, readonly string[]> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (cardDigits: readonly string[]) =>
      replacePotCardDigits(sharedAccountId, cardDigits),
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

export function usePotMonth(
  sharedAccountId: number,
  month: string,
): UseQueryResult<PotMonthMember[]> {
  return useQuery({
    queryKey: ["shared-accounts", "pot-month", sharedAccountId, month],
    queryFn: async () => fetchPotMonth(sharedAccountId, month),
  });
}

export function usePotMovements(
  sharedAccountId: number,
): UseQueryResult<PotMovement[]> {
  return useQuery({
    queryKey: ["shared-accounts", "pot-movements", sharedAccountId],
    queryFn: async () => fetchPotMovements(sharedAccountId),
  });
}

/** A movement changes the pot and a private account at once (VER-07). */
function useMovementMutation<V>(
  action: (variables: V) => Promise<void>,
): UseMutationResult<void, Error, V> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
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

export function useCreatePotMovement(
  sharedAccountId: number,
): UseMutationResult<void, Error, PotMovementInput> {
  return useMovementMutation(async (input: PotMovementInput) =>
    createPotMovement(sharedAccountId, input),
  );
}

export function useUpdatePotMovement(
  sharedAccountId: number,
): UseMutationResult<
  void,
  Error,
  { readonly id: number; readonly input: PotMovementChange }
> {
  return useMovementMutation(
    async ({
      id,
      input,
    }: {
      readonly id: number;
      readonly input: PotMovementChange;
    }) => updatePotMovement(sharedAccountId, id, input),
  );
}

export function useDeletePotMovement(
  sharedAccountId: number,
): UseMutationResult<void, Error, number> {
  return useMovementMutation(async (id: number) =>
    deletePotMovement(sharedAccountId, id),
  );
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
