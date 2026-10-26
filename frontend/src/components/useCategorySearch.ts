import { useMutation, useQuery } from "@tanstack/react-query";

import { createCategory, searchCategories } from "@/components/categoryApi";
import type { Category } from "@/components/categoryApi";
import { useDebouncedValue } from "@/lib/hooks/useDebouncedValue";

const SEARCH_DEBOUNCE_MS = 200;

/** Same key logic as the backend: case-insensitive, trimmed, inner whitespace collapsed. */
function normalize(name: string): string {
  return name.trim().replace(/\s+/gu, " ").toLocaleLowerCase();
}

export type SearchStatus = "idle" | "loading" | "creating";

function statusOf(settled: boolean, creating: boolean): SearchStatus {
  if (creating) {
    return "creating";
  }

  return settled ? "idle" : "loading";
}

interface CategorySearch {
  readonly results: readonly Category[];
  /** Typing stopped, the debounced request finished, and nothing is being created. */
  /** `idle` once typing stopped, the debounced request finished and nothing is being created. */
  readonly status: SearchStatus;
  readonly searchFailed: boolean;
  readonly createFailed: boolean;
  /** True when the typed name has no case-insensitive match and can be created. */
  readonly canCreate: boolean;
  readonly create: () => void;
  readonly resetCreate: () => void;
}

/** Debounced search (200 ms) plus create-on-miss for the category list. */
export function useCategorySearch(
  open: boolean,
  typed: string,
  onCreated: (category: Category) => void,
): CategorySearch {
  const term = useDebouncedValue(typed, SEARCH_DEBOUNCE_MS);
  const search = useQuery({
    queryKey: ["categories", "search", term.trim()],
    queryFn: async ({ signal }) => searchCategories(term.trim(), signal),
    enabled: open,
    staleTime: 0,
  });
  const create = useMutation({
    mutationFn: createCategory,
    onSuccess: onCreated,
  });

  const results = search.data ?? [];
  const wanted = normalize(typed);
  const settled =
    typed === term &&
    !search.isFetching &&
    !search.isError &&
    !create.isPending;
  const exists = results.some((c) => normalize(c.name) === wanted);

  return {
    results,
    status: statusOf(settled, create.isPending),
    searchFailed: search.isError,
    createFailed: create.isError,
    canCreate: settled && wanted !== "" && !exists,
    create: () => {
      create.mutate(typed.trim());
    },
    resetCreate: create.reset,
  };
}
