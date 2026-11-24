import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http as mswHttp, HttpResponse, type JsonBodyType } from "msw";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Toaster } from "@/components/ui/sonner";
import { http } from "@/lib/api/http";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { server } from "@/test/msw-server";

interface Values {
  name: string;
  currency: string;
}

const fields = ["name", "currency"] as const;
const genericMessage =
  "Etwas ist schiefgelaufen. Bitte später erneut versuchen.";

/** Test-only form: the shared form primitives plus server error handling, no feature logic. */
function TestForm({
  rename,
}: {
  rename?: Record<string, string> | undefined;
}): JSX.Element {
  const form = useForm<Values>({ defaultValues: { name: "", currency: "" } });
  const save = form.handleSubmit(async (values) => {
    try {
      await http.post("/things", values);
    } catch (error) {
      handleSubmitError(
        error,
        form.setError,
        rename === undefined ? fields : { fields, rename },
      );
    }
  });

  return (
    <Form {...form}>
      <form
        noValidate
        onSubmit={(event) => {
          void save(event);
        }}
      >
        <FormField
          control={form.control}
          name="name"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Name</FormLabel>
              <FormControl>
                <Input {...field} />
              </FormControl>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={form.control}
          name="currency"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Währung</FormLabel>
              <Select value={field.value} onValueChange={field.onChange}>
                <FormControl>
                  <SelectTrigger ref={field.ref}>
                    <SelectValue />
                  </SelectTrigger>
                </FormControl>
                <SelectContent>
                  <SelectItem value="EUR">EUR</SelectItem>
                </SelectContent>
              </Select>
              <FormMessage />
            </FormItem>
          )}
        />
        <Button type="submit">Speichern</Button>
      </form>
    </Form>
  );
}

function renderForm(rename?: Record<string, string>): void {
  render(
    <>
      <TestForm rename={rename} />
      <Toaster />
    </>,
  );
}

function respondWith(status: number, body: JsonBodyType): void {
  server.use(
    mswHttp.post("/api/v1/things", () => HttpResponse.json(body, { status })),
  );
}

async function submit(): Promise<void> {
  await userEvent
    .setup()
    .click(screen.getByRole("button", { name: "Speichern" }));
}

describe(handleSubmitError, () => {
  afterEach(() => {
    toast.dismiss();
  });

  it("shows 422 messages on their fields and focuses the first one", async () => {
    respondWith(422, {
      message: "The given data was invalid.",
      errors: {
        name: ["Name ist bereits vergeben."],
        currency: ["Währung ist ungültig."],
      },
    });
    renderForm();

    await submit();

    expect(await screen.findByText("Name ist bereits vergeben.")).toBeVisible();
    expect(screen.getByText("Währung ist ungültig.")).toBeVisible();
    expect(screen.getByRole("textbox", { name: "Name" })).toHaveFocus();
    expect(screen.queryByText(genericMessage)).not.toBeInTheDocument();
  });

  it("shows a renamed API field on its form field", async () => {
    respondWith(422, { errors: { name_x: ["Name ist bereits vergeben."] } });
    renderForm({ name_x: "name" });

    await submit();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Name ist bereits vergeben.",
    );
    expect(screen.getByRole("textbox", { name: "Name" })).toHaveFocus();
  });

  it("marks an input with a field error aria-invalid and describes it by the message", async () => {
    respondWith(422, { errors: { name: ["Name ist bereits vergeben."] } });
    renderForm();
    const name = screen.getByRole("textbox", { name: "Name" });

    expect(name).toHaveAttribute("aria-invalid", "false");

    await submit();

    await screen.findByText("Name ist bereits vergeben.");

    expect(name).toHaveAttribute("aria-invalid", "true");
    expect(name).toHaveAccessibleDescription("Name ist bereits vergeben.");
  });

  it("marks a select with a field error aria-invalid and describes it by the message", async () => {
    respondWith(422, { errors: { currency: ["Währung ist ungültig."] } });
    renderForm();
    const currency = screen.getByRole("combobox", { name: "Währung" });

    expect(currency).toHaveAttribute("aria-invalid", "false");

    await submit();

    await screen.findByText("Währung ist ungültig.");

    expect(currency).toHaveAttribute("aria-invalid", "true");
    expect(currency).toHaveAccessibleDescription("Währung ist ungültig.");
  });

  it("announces field errors to assistive technology", async () => {
    respondWith(422, { errors: { name: ["Name ist bereits vergeben."] } });
    renderForm();

    await submit();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Name ist bereits vergeben.",
    );
  });

  it("toasts the messages of unknown fields", async () => {
    respondWith(422, {
      message: "Invalid.",
      errors: {
        name: ["Name ist bereits vergeben."],
        account: ["Das Hauptkonto kann nicht archiviert werden."],
      },
    });
    renderForm();

    await submit();

    expect(
      await screen.findByText("Das Hauptkonto kann nicht archiviert werden."),
    ).toBeVisible();
    expect(screen.getByText("Name ist bereits vergeben.")).toBeVisible();
  });

  it("toasts a generic message for a server error", async () => {
    respondWith(500, { message: "Server Error" });
    renderForm();

    await submit();

    expect(await screen.findByText(genericMessage)).toBeVisible();
    expect(screen.queryByText("Server Error")).not.toBeInTheDocument();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("toasts a generic message when the network fails", async () => {
    server.use(mswHttp.post("/api/v1/things", () => HttpResponse.error()));
    renderForm();

    await submit();

    expect(await screen.findByText(genericMessage)).toBeVisible();
  });

  it("toasts the server message of a client error", async () => {
    respondWith(404, { message: "Nicht gefunden." });
    renderForm();

    await submit();

    expect(await screen.findByText("Nicht gefunden.")).toBeVisible();
    expect(screen.queryByText(genericMessage)).not.toBeInTheDocument();
  });

  it("toasts a generic message for a client error without a usable body", async () => {
    respondWith(403, { reason: "nope" });
    renderForm();

    await submit();

    expect(await screen.findByText(genericMessage)).toBeVisible();
  });

  it("toasts the server message of a 422 that has no field errors", async () => {
    respondWith(422, { message: "Die Daten sind ungültig." });
    renderForm();

    await submit();

    expect(await screen.findByText("Die Daten sind ungültig.")).toBeVisible();
  });

  it("toasts the server message of a 422 with an empty errors map", async () => {
    respondWith(422, { message: "Die Daten sind ungültig.", errors: {} });
    renderForm();

    await submit();

    expect(await screen.findByText("Die Daten sind ungültig.")).toBeVisible();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("toasts a generic message for a 422 with an empty errors map and no message", async () => {
    respondWith(422, { errors: {} });
    renderForm();

    await submit();

    expect(await screen.findByText(genericMessage)).toBeVisible();
  });

  it("renders a server message containing markup as literal text", async () => {
    const markup = "<img src=x onerror=alert(1)>";
    respondWith(400, { message: markup });
    renderForm();

    await submit();

    expect(await screen.findByText(markup)).toBeVisible();
    expect(screen.queryByRole("img")).not.toBeInTheDocument();
  });

  it("clears server errors on the next successful submit", async () => {
    respondWith(422, { errors: { name: ["Name ist bereits vergeben."] } });
    renderForm();
    await submit();

    expect(await screen.findByText("Name ist bereits vergeben.")).toBeVisible();

    respondWith(201, { ok: true });
    await submit();

    expect(
      screen.queryByText("Name ist bereits vergeben."),
    ).not.toBeInTheDocument();
    expect(screen.getByRole("textbox", { name: "Name" })).toHaveAttribute(
      "aria-invalid",
      "false",
    );
  });
});
