import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  activatePot,
  deactivatePot,
  fetchPot,
  type Pot,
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
