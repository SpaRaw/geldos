import { http as mswHttp, HttpResponse, type JsonBodyType } from "msw";
import type { Path, UseFormSetError } from "react-hook-form";

import { http } from "@/lib/api/http";
import {
  applyServerErrors,
  readValidationErrors,
} from "@/lib/forms/applyServerErrors";
import { server } from "@/test/msw-server";

interface Values {
  name: string;
  email: string;
  items: { label: string }[];
}

const fields: readonly Path<Values>[] = ["name", "email", "items.0.label"];

/** Produces the real error object the http client throws for a failed request. */
async function failWith(status: number, body: JsonBodyType): Promise<unknown> {
  server.use(
    mswHttp.post("/api/v1/things", () => HttpResponse.json(body, { status })),
  );

  try {
    await http.post("/things", {});
  } catch (error) {
    return error;
  }

  throw new Error("Expected the request to fail.");
}

function apply(error: unknown): {
  setError: ReturnType<typeof vi.fn<UseFormSetError<Values>>>;
  unknown: string[];
} {
  const setError = vi.fn<UseFormSetError<Values>>();

  return {
    setError,
    unknown: applyServerErrors<Values>(error, setError, fields),
  };
}

describe(applyServerErrors, () => {
  it("sets a server error on every known field and returns nothing", async () => {
    const error = await failWith(422, {
      message: "The given data was invalid.",
      errors: { name: ["Name is required."], email: ["Email is taken."] },
    });

    const { setError, unknown } = apply(error);

    expect(setError).toHaveBeenCalledTimes(2);
    expect(setError).toHaveBeenNthCalledWith(
      1,
      "name",
      { type: "server", message: "Name is required." },
      { shouldFocus: true },
    );
    expect(setError).toHaveBeenNthCalledWith(
      2,
      "email",
      { type: "server", message: "Email is taken." },
      { shouldFocus: false },
    );
    expect(unknown).toStrictEqual([]);
  });

  it("joins several messages of one field", async () => {
    const error = await failWith(422, {
      errors: { name: ["Too short.", "Must not contain digits."] },
    });

    const { setError } = apply(error);

    expect(setError).toHaveBeenCalledExactlyOnceWith(
      "name",
      { type: "server", message: "Too short. Must not contain digits." },
      { shouldFocus: true },
    );
  });

  it("maps nested field paths", async () => {
    const error = await failWith(422, {
      errors: { "items.0.label": ["Label is required."] },
    });

    const { setError, unknown } = apply(error);

    expect(setError).toHaveBeenCalledExactlyOnceWith(
      "items.0.label",
      { type: "server", message: "Label is required." },
      { shouldFocus: true },
    );
    expect(unknown).toStrictEqual([]);
  });

  it("returns the messages of unknown fields instead of setting them", async () => {
    const error = await failWith(422, {
      errors: {
        name: ["Name is required."],
        account: ["Main account cannot be archived."],
        other: ["First.", "Second."],
      },
    });

    const { setError, unknown } = apply(error);

    expect(setError).toHaveBeenCalledExactlyOnceWith(
      "name",
      { type: "server", message: "Name is required." },
      { shouldFocus: true },
    );
    expect(unknown).toStrictEqual([
      "Main account cannot be archived.",
      "First.",
      "Second.",
    ]);
  });

  it.each([
    ["a non-422 response", 500, { message: "Server Error" }],
    ["a 403 response", 403, { message: "Forbidden." }],
    ["a 422 without errors", 422, { message: "Invalid." }],
    [
      "a 422 with an empty errors map",
      422,
      { message: "Invalid.", errors: {} },
    ],
    ["a 422 with a malformed errors map", 422, { errors: { name: "nope" } }],
    ["a 422 with a non-object body", 422, "oops"],
  ])("ignores %s", async (_label, status, body) => {
    const error = await failWith(status, body);

    const { setError, unknown } = apply(error);

    expect(setError).not.toHaveBeenCalled();
    expect(unknown).toStrictEqual([]);
  });

  it.each([
    ["a plain Error", new Error("boom")],
    ["a string", "boom"],
    ["undefined", undefined],
  ])("ignores %s that is not an HTTP error", (_label, error) => {
    const { setError, unknown } = apply(error);

    expect(setError).not.toHaveBeenCalled();
    expect(unknown).toStrictEqual([]);
  });
});

describe(readValidationErrors, () => {
  it("reads the field errors of a 422", async () => {
    const error = await failWith(422, { errors: { name: ["Required."] } });

    expect(readValidationErrors(error)).toStrictEqual({ name: ["Required."] });
  });

  it("returns null for a 422 without any field error so the caller can toast it", async () => {
    const error = await failWith(422, { message: "Invalid.", errors: {} });

    expect(readValidationErrors(error)).toBeNull();
  });
});
