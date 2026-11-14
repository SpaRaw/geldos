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
  createPotMovement,
  createPotMovementRule,
  deletePotMovement,
  fetchPotMovements,
  updatePotMovement,
  type PotMovement,
  type PotMovementChange,
  type PotMovementInput,
  type PotMovementRuleInput,
} from "@/features/shared-accounts/potApi";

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
