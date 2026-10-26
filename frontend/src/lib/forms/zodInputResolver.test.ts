import { z } from "zod";

import { zodInputResolver } from "@/lib/forms/zodInputResolver";

const options = { fields: {}, shouldUseNativeValidation: false };

describe(zodInputResolver, () => {
  it("keeps the raw input as the form value when it is valid", async () => {
    const resolve = zodInputResolver(
      z.object({ amount: z.string().transform((value) => Number(value)) }),
    );

    const result = await resolve({ amount: "12" }, undefined, options);

    expect(result).toStrictEqual({ values: { amount: "12" }, errors: {} });
  });

  it("returns the field errors when the input is invalid", async () => {
    const resolve = zodInputResolver(z.object({ amount: z.string().min(1) }));

    const result = await resolve({ amount: "" }, undefined, options);

    expect(result.errors).toHaveProperty("amount");
    expect(result.values).toStrictEqual({});
  });
});
