const FRIEND_PATH = /^\/f\/[\w-]+$/u;

/**
 * The in-app path (`/f/<token>?e=..&c=..`) of a scanned friend QR, or `null`
 * for anything that is not a friend url of this origin.
 */
export function friendPathFrom(raw: string, origin: string): string | null {
  let url: URL;

  try {
    url = new URL(raw);
  } catch {
    return null;
  }

  const plain = url.username === "" && url.password === "";

  return url.origin === origin && plain && FRIEND_PATH.test(url.pathname)
    ? `${url.pathname}${url.search}`
    : null;
}
