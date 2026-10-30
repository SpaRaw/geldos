import { expect, type APIRequestContext } from "@playwright/test";

interface MailpitSummary {
  readonly ID: string;
}

interface MailpitSearch {
  readonly messages: readonly MailpitSummary[];
}

interface MailpitMessage {
  readonly Text: string;
}

/** `./task e2e` starts a throwaway Mailpit on the app port + 1000 (see bin/serve-e2e). */
function mailpitUrl(): string {
  const appPort = Number(process.env["E2E_PORT"] ?? "8100");

  return `http://127.0.0.1:${String(appPort + 1000)}/api/v1`;
}

/** Waits until a mail to `email` (optionally with `subject` in its subject) arrived and returns its plain text body. */
export async function waitForMailText(
  request: APIRequestContext,
  email: string,
  subject?: string,
): Promise<string> {
  let id = "";

  await expect
    .poll(
      async () => {
        const response = await request.get(`${mailpitUrl()}/search`, {
          params: {
            query:
              subject === undefined
                ? `to:"${email}"`
                : `to:"${email}" subject:"${subject}"`,
          },
        });
        expect(response.ok()).toBe(true);
        const body = (await response.json()) as MailpitSearch;
        id = body.messages[0]?.ID ?? "";

        return id;
      },
      { timeout: 30_000 },
    )
    .not.toBe("");

  const message = await request.get(`${mailpitUrl()}/message/${id}`);
  expect(message.ok()).toBe(true);

  return ((await message.json()) as MailpitMessage).Text;
}

/** The first link in the mail text that contains `fragment`. */
export function linkIn(text: string, fragment: string): string {
  const match = new RegExp(
    `https?://[^\\s<>()\\[\\]]*${fragment}[^\\s<>()\\[\\]]*`,
    "u",
  ).exec(text);

  if (match === null) {
    throw new Error(`No link containing "${fragment}" in the mail`);
  }

  return match[0];
}
