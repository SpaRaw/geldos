import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  archiveAccount,
  createAccount,
  fetchAccounts,
  renameAccount,
  replaceCardDigits,
  unarchiveAccount,
  type Account,
  type CreateAccountInput,
} from "@/features/accounts/api";

/** Prefix of every accounts query. Other features invalidate it after booking transactions. */
export const accountsKey = ["accounts"] as const;

export function useAccounts(
  includeArchived: boolean,
): UseQueryResult<Account[]> {
  return useQuery({
    queryKey: [...accountsKey, { archived: includeArchived }],
    queryFn: async () => fetchAccounts(includeArchived),
  });
}

function useInvalidatingMutation<V>(
  action: (variables: V) => Promise<Account>,
): UseMutationResult<Account, Error, V> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: accountsKey }),
  });
}

export function useCreateAccount(): UseMutationResult<
  Account,
  Error,
  CreateAccountInput
> {
  return useInvalidatingMutation(createAccount);
}

export function useRenameAccount(): UseMutationResult<
  Account,
  Error,
  { readonly id: number; readonly name: string }
> {
  return useInvalidatingMutation(async ({ id, name }) =>
    renameAccount(id, name),
  );
}

export function useReplaceCardDigits(): UseMutationResult<
  Account,
  Error,
  { readonly id: number; readonly cardDigits: readonly string[] }
> {
  return useInvalidatingMutation(async ({ id, cardDigits }) =>
    replaceCardDigits(id, cardDigits),
  );
}

export function useArchiveAccount(): UseMutationResult<Account, Error, number> {
  return useInvalidatingMutation(archiveAccount);
}

export function useUnarchiveAccount(): UseMutationResult<
  Account,
  Error,
  number
> {
  return useInvalidatingMutation(unarchiveAccount);
}
