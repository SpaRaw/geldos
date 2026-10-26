import { QueryClientProvider } from "@tanstack/react-query";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";
import type { JSX } from "react";
import { Controller, useForm } from "react-hook-form";

import { createQueryClient } from "@/app/query-client";
import { CategoryCombobox } from "@/components/CategoryCombobox";
import { server } from "@/test/msw-server";

interface FormValues {
  categoryId: number | null;
}

let submitted: FormValues | null = null;

function Harness(): JSX.Element {
  const { control, handleSubmit } = useForm<FormValues>({
    defaultValues: { categoryId: null },
  });

  return (
    <form
      onSubmit={(event) => {
        void handleSubmit((values) => {
          submitted = values;
        })(event);
      }}
    >
      <Controller
        control={control}
        name="categoryId"
        render={({ field }) => (
          <CategoryCombobox
            value={field.value}
            onChange={field.onChange}
            onBlur={field.onBlur}
          />
        )}
      />
      <button type="submit">Speichern</button>
    </form>
  );
}

function renderHarness(): void {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <Harness />
    </QueryClientProvider>,
  );
}

const food = { id: 7, name: "Lebensmittel" };
const rent = { id: 8, name: "Miete" };

function useSearch(
  rows: Record<string, readonly unknown[]>,
  seen: string[],
): void {
  server.use(
    http.get("/api/v1/categories", ({ request }) => {
      const q = new URL(request.url).searchParams.get("q") ?? "";
      seen.push(q);

      return HttpResponse.json({ data: rows[q] ?? [] });
    }),
  );
}

describe(CategoryCombobox, () => {
  beforeEach(() => {
    submitted = null;
    vi.stubGlobal(
      "ResizeObserver",
      class {
        observe = vi.fn();
        unobserve = vi.fn();
        disconnect = vi.fn();
      },
    );
    Object.defineProperty(Element.prototype, "scrollIntoView", {
      configurable: true,
      value: vi.fn(),
    });
  });

  it("exposes combobox semantics and opens a searchable list", async () => {
    useSearch({ "": [food, rent] }, []);
    renderHarness();

    const trigger = screen.getByRole("combobox", {
      name: "Kategorie: Kategorie wählen",
    });

    expect(trigger).toHaveAttribute("aria-expanded", "false");

    await userEvent.click(trigger);

    expect(trigger).toHaveAttribute("aria-expanded", "true");
    expect(
      await screen.findByRole("option", { name: "Lebensmittel" }),
    ).toBeInTheDocument();
    expect(screen.getByRole("option", { name: "Miete" })).toBeInTheDocument();
  });

  it("debounces the search by 200 ms and sends q", async () => {
    const seen: string[] = [];
    useSearch({ "": [food], le: [food] }, seen);
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await screen.findByRole("option", { name: "Lebensmittel" });

    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "le",
    );

    await waitFor(() => {
      expect(seen).toContain("le");
    });

    expect(seen).not.toContain("l");
  });

  it("selects with the keyboard and submits the category id", async () => {
    useSearch({ "": [food, rent] }, []);
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await screen.findByRole("option", { name: "Miete" });

    await userEvent.keyboard("{ArrowDown}{Enter}");

    await waitFor(() => {
      expect(
        screen.getByRole("combobox", { name: "Kategorie: Miete" }),
      ).toBeInTheDocument();
    });

    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));

    await waitFor(() => {
      expect(submitted).toStrictEqual({ categoryId: 8 });
    });
  });

  it("offers to create an unknown name and selects the returned row", async () => {
    useSearch({ "": [], Sparen: [] }, []);
    let body: unknown = null;
    server.use(
      http.post("/api/v1/categories", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json(
          { data: { id: 21, name: "Sparen" } },
          { status: 201 },
        );
      }),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "Sparen",
    );

    await userEvent.click(
      await screen.findByRole("option", { name: "„Sparen“ anlegen" }),
    );

    await waitFor(() => {
      expect(
        screen.getByRole("combobox", { name: "Kategorie: Sparen" }),
      ).toBeInTheDocument();
    });

    expect(body).toStrictEqual({ name: "Sparen" });

    await userEvent.click(screen.getByRole("button", { name: "Speichern" }));
    await waitFor(() => {
      expect(submitted).toStrictEqual({ categoryId: 21 });
    });
  });

  it("accepts a 200 answer (category already existed) on create", async () => {
    useSearch({ "": [], Neu: [] }, []);
    server.use(
      http.post("/api/v1/categories", () =>
        HttpResponse.json({ data: { id: 9, name: "Neu" } }, { status: 200 }),
      ),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "Neu",
    );

    await userEvent.click(
      await screen.findByRole("option", { name: "„Neu“ anlegen" }),
    );

    expect(
      await screen.findByRole("combobox", { name: "Kategorie: Neu" }),
    ).toBeInTheDocument();
  });

  it("does not offer a case-insensitive duplicate as new", async () => {
    const seen: string[] = [];
    useSearch({ "": [food], lebensmittel: [food] }, seen);
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "lebensmittel",
    );

    await waitFor(() => {
      expect(seen).toContain("lebensmittel");
    });
    await waitFor(() => {
      expect(screen.getByRole("status")).toBeEmptyDOMElement();
    });

    expect(
      screen.getByRole("option", { name: "Lebensmittel" }),
    ).toBeInTheDocument();
    expect(screen.queryByText(/anlegen/u)).not.toBeInTheDocument();
  });

  it("shows visible loading text while searching", async () => {
    server.use(
      http.get("/api/v1/categories", async () => {
        await delay(200);

        return HttpResponse.json({ data: [food] });
      }),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));

    const loading = await screen.findByText("Suche läuft ...");

    expect(loading).toBeVisible();
    expect(loading).not.toHaveClass("sr-only");

    await screen.findByRole("option", { name: "Lebensmittel" });
  });

  it("shows creating text while the category is created", async () => {
    useSearch({ "": [], X: [] }, []);
    server.use(
      http.post("/api/v1/categories", async () => {
        await delay(200);

        return HttpResponse.json({ data: { id: 9, name: "X" } });
      }),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "X",
    );
    await userEvent.click(await screen.findByText(/anlegen/u));

    expect(
      await screen.findByText("Kategorie wird angelegt ..."),
    ).toBeVisible();

    await waitFor(() => {
      expect(screen.queryByText("Kategorie wird angelegt ...")).toBeNull();
    });
  });

  it("shows the error without loading text when search fails", async () => {
    server.use(
      http.get("/api/v1/categories", () =>
        HttpResponse.json({ message: "no" }, { status: 500 }),
      ),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));

    expect(await screen.findByRole("alert")).toBeInTheDocument();

    await waitFor(() => {
      expect(screen.queryByText("Suche läuft ...")).not.toBeInTheDocument();
    });

    expect(screen.queryByText("Keine Kategorien gefunden.")).toBeNull();
  });

  it("disables the trigger while disabled", () => {
    render(
      <QueryClientProvider client={createQueryClient()}>
        <CategoryCombobox value={null} onChange={vi.fn()} disabled />
      </QueryClientProvider>,
    );

    expect(screen.getByRole("combobox")).toBeDisabled();
  });

  it("shows an error when create fails", async () => {
    useSearch({ "": [], X: [] }, []);
    server.use(
      http.post("/api/v1/categories", () =>
        HttpResponse.json({ message: "no" }, { status: 500 }),
      ),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.type(
      screen.getByRole("combobox", { name: "Kategoriesuche" }),
      "X",
    );

    await userEvent.click(
      await screen.findByRole("option", { name: "„X“ anlegen" }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Kategorie konnte nicht angelegt werden",
    );
  });

  it("shows an error when the search fails", async () => {
    server.use(
      http.get("/api/v1/categories", () =>
        HttpResponse.json({ message: "no" }, { status: 500 }),
      ),
    );
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Kategorien konnten nicht geladen werden",
    );
  });

  it("shows the empty hint when nothing exists", async () => {
    useSearch({ "": [] }, []);
    renderHarness();
    await userEvent.click(screen.getByRole("combobox"));

    expect(
      await screen.findByText("Keine Kategorien gefunden."),
    ).toBeInTheDocument();
  });
});
