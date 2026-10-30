import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import { currentUserKey } from "@/features/identity/queries";
import {
  fetchSettings,
  removeAvatar,
  updateSettings,
  uploadAvatar,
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

/** Uploads a new profile picture; the cached user is refreshed so every Avatar updates. */
export function useUploadAvatar(): UseMutationResult<
  string | null,
  Error,
  File
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: uploadAvatar,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: currentUserKey }),
  });
}

export function useRemoveAvatar(): UseMutationResult<void, Error, void> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: removeAvatar,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: currentUserKey }),
  });
}
