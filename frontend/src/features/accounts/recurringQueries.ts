import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  createRecurring,
  endRecurring,
  fetchRecurring,
  updateRecurring,
  type CreateRecurringInput,
  type Recurring,
  type RecurringChange,
} from "@/features/accounts/recurringApi";

export const recurringKey = ["recurring-transactions"] as const;

export function useRecurring(): UseQueryResult<Recurring[]> {
  return useQuery({ queryKey: recurringKey, queryFn: fetchRecurring });
}

export function useCreateRecurring(): UseMutationResult<
  Recurring,
  Error,
  CreateRecurringInput
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: createRecurring,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: recurringKey }),
  });
}

export function useUpdateRecurring(): UseMutationResult<
  Recurring,
  Error,
  { readonly id: number; readonly change: RecurringChange }
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, change }) => updateRecurring(id, change),
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: recurringKey }),
  });
}

export function useEndRecurring(): UseMutationResult<void, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: endRecurring,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: recurringKey }),
  });
}
