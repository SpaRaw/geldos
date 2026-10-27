import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  fetchSettings,
  updateSettings,
  type Settings,
  type SettingsChanges,
} from "@/features/settings/api";

export const settingsKey = ["settings"] as const;

export function useSettings(): UseQueryResult<Settings> {
  return useQuery({ queryKey: settingsKey, queryFn: fetchSettings });
}

/** Saves a partial change; the server answer replaces the cached settings. */
export function useUpdateSettings(): UseMutationResult<
  Settings,
  Error,
  SettingsChanges
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: updateSettings,
    onSuccess: (settings) => {
      queryClient.setQueryData(settingsKey, settings);
    },
  });
}
