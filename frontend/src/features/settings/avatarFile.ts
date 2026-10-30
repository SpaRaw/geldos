export const AVATAR_TYPES = ["image/jpeg", "image/png", "image/webp"] as const;
export const AVATAR_MAX_MEGABYTES = 5;

const BYTES_PER_MEGABYTE = 1024 * 1024;

export type AvatarFileProblem = "type" | "size";

/** UX pre-check only; the server validates again. */
export function checkAvatarFile(file: File): AvatarFileProblem | null {
  if (!AVATAR_TYPES.some((type) => type === file.type)) {
    return "type";
  }

  return file.size > AVATAR_MAX_MEGABYTES * BYTES_PER_MEGABYTE ? "size" : null;
}
