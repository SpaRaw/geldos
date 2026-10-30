import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  createSharedAccount,
  fetchSharedAccount,
  inviteSharedAccountMember,
  listInvitableFriends,
  listSharedAccounts,
  setTargetAccount,
  updateSharedAccount,
  type CreateSharedAccountInput,
  type Member,
  type SharedAccount,
  type UpdateSharedAccountInput,
} from "@/features/shared-accounts/api";

const listKey = ["shared-accounts", "list"] as const;
const friendsKey = ["shared-accounts", "friends"] as const;
const detailKey = (id: number): readonly unknown[] => [
  "shared-accounts",
  "detail",
  id,
];

export function useSharedAccounts(): UseQueryResult<readonly SharedAccount[]> {
  return useQuery({ queryKey: listKey, queryFn: listSharedAccounts });
}

export function useSharedAccount(id: number): UseQueryResult<SharedAccount> {
  return useQuery({
    queryKey: detailKey(id),
    queryFn: async () => fetchSharedAccount(id),
    retry: false,
  });
}

export function useInvitableFriends(): UseQueryResult<readonly Member[]> {
  return useQuery({
    queryKey: friendsKey,
    queryFn: listInvitableFriends,
  });
}

/** Refreshes the list and every group detail after a settings change. */
function useInvalidatingMutation<V, R>(
  action: (variables: V) => Promise<R>,
): UseMutationResult<R, Error, V> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: ["shared-accounts"] }),
  });
}

export function useUpdateSharedAccount(
  id: number,
): UseMutationResult<SharedAccount, Error, UpdateSharedAccountInput> {
  return useInvalidatingMutation(async (input: UpdateSharedAccountInput) =>
    updateSharedAccount(id, input),
  );
}

export function useInviteSharedAccountMember(
  id: number,
): UseMutationResult<SharedAccount, Error, number> {
  return useInvalidatingMutation(async (userId: number) =>
    inviteSharedAccountMember(id, userId),
  );
}

export function useSetTargetAccount(
  id: number,
): UseMutationResult<Member, Error, number | null> {
  return useInvalidatingMutation(async (accountId: number | null) =>
    setTargetAccount(id, accountId),
  );
}

export function useCreateSharedAccount(): UseMutationResult<
  SharedAccount,
  Error,
  CreateSharedAccountInput
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: createSharedAccount,
    onSuccess: async (created) => {
      queryClient.setQueryData(detailKey(created.id), created);
      await queryClient.invalidateQueries({ queryKey: listKey });
    },
  });
}
