import { execFile } from "node:child_process";
import path from "node:path";
import { promisify } from "node:util";

const run = promisify(execFile);

/**
 * Runs an artisan command against the E2E server's database. Docker mode execs into the
 * `geldos-e2e-<port>` container (bin/serve-e2e); native mode (`GELDOS_PHP=native`, CI) runs
 * php against the same throwaway SQLite file. No test-only HTTP route is needed.
 */
export async function artisan(...args: readonly string[]): Promise<string> {
  const port = process.env["E2E_PORT"] ?? "8100";

  if (process.env["GELDOS_PHP"] === "native") {
    const backend = path.resolve(import.meta.dirname, "../../backend");
    const { stdout } = await run("php", ["artisan", ...args], {
      cwd: backend,
      env: {
        ...process.env,
        APP_ENV: "local",
        DB_CONNECTION: "sqlite",
        DB_DATABASE: path.join(backend, `storage/e2e-${port}.sqlite`),
        DB_BUSY_TIMEOUT: "10000",
        DB_JOURNAL_MODE: "WAL",
        DB_TRANSACTION_MODE: "IMMEDIATE",
      },
    });

    return stdout;
  }

  const { stdout } = await run("docker", [
    "exec",
    `geldos-e2e-${port}`,
    "php",
    "artisan",
    ...args,
  ]);

  return stdout;
}
