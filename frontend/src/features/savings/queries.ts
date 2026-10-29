import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import {
  createSavingsGoal,
  deleteSavingsGoal,
  fetchSavingsGoals,
  updateSavingsGoal,
  type SavingsGoal,
  type SavingsGoalInput,
} from "@/features/savings/api";

/**
 * Nested under the accounts prefix: a goal's amount is the linked account's balance,
 * so every accounts invalidation (e.g. after a transfer) refreshes the goals too.
 */
export const savingsGoalsKey = [...accountsKey, "savings-goals"] as const;

export function useSavingsGoals(): UseQueryResult<SavingsGoal[]> {
  return useQuery({
    queryKey: savingsGoalsKey,
    queryFn: fetchSavingsGoals,
  });
}

export function useCreateSavingsGoal(): UseMutationResult<
  SavingsGoal,
  Error,
  SavingsGoalInput
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: createSavingsGoal,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: savingsGoalsKey }),
  });
}

export function useUpdateSavingsGoal(): UseMutationResult<
  SavingsGoal,
  Error,
  { readonly id: number; readonly input: SavingsGoalInput }
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, input }) => updateSavingsGoal(id, input),
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: savingsGoalsKey }),
  });
}

export function useDeleteSavingsGoal(): UseMutationResult<void, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: deleteSavingsGoal,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: savingsGoalsKey }),
  });
}
