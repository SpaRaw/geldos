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

/** One leading slash, no protocol-relative `//`, no backslash (browsers read `\\` as `/`). */
function isRootRelative(path: string): boolean {
  return path.startsWith("/") && !path.startsWith("//") && !path.includes("\\");
}

/**
 * Returns `raw` only when it is a relative path on this origin, else `/`.
 * Rejects protocol-relative (`//evil.com`), absolute (`https:`), backslash and control-character tricks.
 */
export function safeNextPath(raw: string | null): string {
  if (raw === null || !isRootRelative(raw) || hasControlCharacter(raw)) {
    return FALLBACK;
  }

  try {
    const url = new URL(raw, window.location.origin);
    const normalized = `${url.pathname}${url.search}${url.hash}`;

    // Dot segments can normalize to a protocol-relative path (`/.//evil.com` becomes `//evil.com`).
    return url.origin === window.location.origin && isRootRelative(normalized)
      ? normalized
      : FALLBACK;
  } catch {
    return FALLBACK;
  }
}
