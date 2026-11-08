import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { account, cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

async function openDialog(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole(
      "button",
      { name: "Kartenendziffern von Bargeld" },
      { timeout: 5000 },
    ),
  );

  return screen.findByRole("dialog", { name: "Kartenendziffern" });
}

describe("account card digits", () => {
  it("lists, adds and removes digits and saves the whole list", async () => {
    csrfOk();
    const withDigits = account({
      ...cash,
      card_digits: ["0042", "1234"],
    });
    mockList([main, withDigits]);
    let body: unknown = null;
    server.use(
      http.put("/api/v1/accounts/2/card-digits", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({
          data: { ...withDigits, card_digits: ["0042", "9876"] },
        });
      }),
    );
    renderRoute("/accounts");

    const dialog = await openDialog();
    const list = within(dialog).getByRole("list", { name: "Kartenendziffern" });

    expect(within(list).getAllByRole("listitem")).toHaveLength(2);
    expect(within(list).getByText("0042")).toBeVisible();

    await userEvent.click(
      within(dialog).getByRole("button", { name: "1234 entfernen" }),
    );

    const input = within(dialog).getByLabelText("Letzte 4 Ziffern der Karte");

    await userEvent.type(input, "9876");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Hinzufügen" }),
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(
      await screen.findByText("Kartenendziffern gespeichert."),
    ).toBeVisible();
    expect(body).toStrictEqual({ card_digits: ["0042", "9876"] });
  });

  it("gives the digit input a numeric keypad and a length of 4", async () => {
    mockList([main, cash]);
    renderRoute("/accounts");

    const input = within(await openDialog()).getByLabelText(
      "Letzte 4 Ziffern der Karte",
    );

    expect(input).toHaveAttribute("inputmode", "numeric");
    expect(input).toHaveAttribute("maxlength", "4");
  });

  it("refuses invalid and duplicate entries before saving", async () => {
    csrfOk();
    mockList([main, account({ ...cash, card_digits: ["1234"] })]);
    renderRoute("/accounts");

    const dialog = await openDialog();
    const input = within(dialog).getByLabelText("Letzte 4 Ziffern der Karte");
    const add = within(dialog).getByRole("button", { name: "Hinzufügen" });

    await userEvent.type(input, "12");
    await userEvent.click(add);

    expect(
      await within(dialog).findByText("Genau 4 Ziffern eingeben."),
    ).toBeVisible();

    await userEvent.clear(input);
    await userEvent.type(input, "1234");
    await userEvent.click(add);

    expect(
      await within(dialog).findByText(
        "Diese Ziffern stehen schon in der Liste.",
      ),
    ).toBeVisible();
    expect(within(dialog).getAllByRole("listitem")).toHaveLength(1);
  });

  it("shows a server 422 at the field", async () => {
    csrfOk();
    mockList([main, cash]);
    server.use(
      http.put("/api/v1/accounts/2/card-digits", () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: { "card_digits.0": ["Serverfehler Ziffern."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/accounts");

    const dialog = await openDialog();
    await userEvent.type(
      within(dialog).getByLabelText("Letzte 4 Ziffern der Karte"),
      "5555",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Hinzufügen" }),
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(
      await within(dialog).findByText("Serverfehler Ziffern."),
    ).toBeVisible();
    expect(screen.getByRole("dialog")).toBeVisible();
  });

  it("offers no card digits action for archived accounts", async () => {
    mockList(
      [main],
      [
        account({
          id: 3,
          name: "Altes",
          is_main: false,
          archived_at: "2026-01-01T00:00:00Z",
        }),
      ],
    );
    renderRoute("/accounts");
    await userEvent.click(
      await screen.findByLabelText("Archivierte anzeigen", undefined, {
        timeout: 5000,
      }),
    );

    expect(await screen.findByText("Altes")).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Kartenendziffern von Altes" }),
    ).not.toBeInTheDocument();
  });
});
