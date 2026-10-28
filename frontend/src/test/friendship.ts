import { http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";

export const token = "A".repeat(43);
export const landing = `/f/${token}`;
export const qrLanding = `${landing}?e=1999999999&c=signedcode`;

export const bob = { id: 2, username: "bob" };
export const carla = { id: 3, username: "carla" };

export function mockPreview(): void {
  server.use(
    http.get(`/api/v1/friend-link/${token}`, () =>
      HttpResponse.json({ user: bob }),
    ),
  );
}

/** Records the JSON body of each call to the endpoint. */
export function recordPost(
  path: string,
  response: () => Response,
): { bodies: unknown[] } {
  const bodies: unknown[] = [];
  server.use(
    http.post(path, async ({ request }) => {
      bodies.push(await request.json());

      return response();
    }),
  );

  return { bodies };
}

export const sent = (): Response =>
  HttpResponse.json(
    { data: { id: 9, status: "pending", user: bob } },
    { status: 201 },
  );

export function mockLists(
  options: {
    friends?: readonly { id: number; username: string }[];
    incoming?: readonly { id: number; status: string; user: typeof bob }[];
    outgoing?: readonly { id: number; status: string; user: typeof bob }[];
  } = {},
): void {
  server.use(
    http.get("/api/v1/friends", () =>
      HttpResponse.json({ data: options.friends ?? [] }),
    ),
    http.get("/api/v1/friend-requests", () =>
      HttpResponse.json({
        data: {
          incoming: options.incoming ?? [],
          outgoing: options.outgoing ?? [],
        },
      }),
    ),
  );
}
