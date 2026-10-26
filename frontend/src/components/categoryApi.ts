import { z } from "zod";

import { http } from "@/lib/api/http";

export const categorySchema = z.object({
  id: z.number(),
  name: z.string(),
});

export type Category = z.infer<typeof categorySchema>;

const categoryListSchema = z.object({ data: z.array(categorySchema) });
const categoryOneSchema = z.object({ data: categorySchema });

export async function searchCategories(
  q: string,
  signal: AbortSignal,
): Promise<readonly Category[]> {
  const response = await http.get<unknown>("/categories", {
    params: { q },
    signal,
  });

  return categoryListSchema.parse(response.data).data;
}

/** Finds the category by name (case-insensitive) or creates it. The API answers 200 or 201. */
export async function createCategory(name: string): Promise<Category> {
  const response = await http.post<unknown>("/categories", { name });

  return categoryOneSchema.parse(response.data).data;
}
