import { setupServer } from "msw/node";

/** Shared MSW server. Register per-test handlers with `server.use(...)`. */
export const server = setupServer();
