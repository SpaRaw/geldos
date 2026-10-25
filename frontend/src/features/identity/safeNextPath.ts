const FALLBACK = "/";
const SPACE = 0x20;
const DELETE = 0x7f;

function hasControlCharacter(value: string): boolean {
  for (let index = 0; index < value.length; index += 1) {
    const code = value.charCodeAt(index);

    if (code < SPACE || code === DELETE) {
      return true;
    }
  }

  return false;
}

/**
 * Returns `raw` only when it is a relative path on this origin, else `/`.
 * Rejects protocol-relative (`//evil.com`), absolute (`https:`), backslash and control-character tricks.
 */
export function safeNextPath(raw: string | null): string {
  if (
    raw === null ||
    !raw.startsWith("/") ||
    raw.startsWith("//") ||
    raw.includes("\\") ||
    hasControlCharacter(raw)
  ) {
    return FALLBACK;
  }

  try {
    const url = new URL(raw, window.location.origin);

    return url.origin === window.location.origin
      ? `${url.pathname}${url.search}${url.hash}`
      : FALLBACK;
  } catch {
    return FALLBACK;
  }
}
