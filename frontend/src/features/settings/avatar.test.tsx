import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession, testUser } from "@/test/session";

const MAX_BYTES = 5 * 1024 * 1024;

function pngFile(name = "me.png", size = 1024): File {
  const file = new File(["x"], name, { type: "image/png" });
  Object.defineProperty(file, "size", { value: size });

  return file;
}

async function openProfile(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Profil öffnen" }),
  );

  return screen.findByRole("dialog", { name: "Profil" });
}

/** Stateful user + avatar endpoints, like the server. */
function mockAvatarApi(initial: string | null = null): {
  uploads: string[];
  removed: () => number;
} {
  let url = initial;
  let removals = 0;
  const uploads: string[] = [];
  server.use(
    http.get("/api/v1/user", () =>
      HttpResponse.json({ ...testUser, avatar_url: url }),
    ),
    http.post("/api/v1/profile/avatar", async ({ request }) => {
      // Newer Node 24 releases (seen on 24.22) fail request.formData() on a body built from a jsdom File,
      // so read the file name of the "avatar" part from the raw body.
      const body = await request.text();
      const filename = /name="avatar"; filename="([^"]+)"/u.exec(body)?.[1];
      if (filename !== undefined) {
        uploads.push(filename);
      }
      url = "/api/v1/users/1/avatar?v=abc";

      return HttpResponse.json({ avatar_url: url });
    }),
    http.delete("/api/v1/profile/avatar", () => {
      url = null;
      removals += 1;

      return new HttpResponse(null, { status: 204 });
    }),
  );

  return { uploads, removed: () => removals };
}

describe("profile picture", () => {
  beforeEach(() => {
    mockSession();
  });

  it("offers only image types to pick and has no remove button without a picture", async () => {
    mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    expect(within(sheet).getByLabelText("Bild auswählen")).toHaveAttribute(
      "accept",
      "image/jpeg,image/png,image/webp",
    );
    expect(
      within(sheet).queryByRole("button", { name: "Bild entfernen" }),
    ).not.toBeInTheDocument();
  });

  it("blocks a file over 5 MB before any upload", async () => {
    const api = mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.upload(
      within(sheet).getByLabelText("Bild auswählen"),
      pngFile("big.png", MAX_BYTES + 1),
    );

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "höchstens 5 MB",
    );
    expect(
      within(sheet).queryByRole("button", { name: "Hochladen" }),
    ).not.toBeInTheDocument();
    expect(api.uploads).toHaveLength(0);
  });

  it("blocks a wrong file type before any upload", async () => {
    const api = mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent
      .setup({ applyAccept: false })
      .upload(
        within(sheet).getByLabelText("Bild auswählen"),
        new File(["x"], "doc.pdf", { type: "application/pdf" }),
      );

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "JPG, PNG oder WebP",
    );
    expect(api.uploads).toHaveLength(0);
  });

  it("previews the picked file, uploads it and shows the new picture", async () => {
    const api = mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.upload(
      within(sheet).getByLabelText("Bild auswählen"),
      pngFile(),
    );

    expect(await within(sheet).findByTestId("avatar-preview")).toHaveAttribute(
      "src",
      expect.stringMatching(/^data:image\/png/),
    );

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Hochladen" }),
    );

    await waitFor(() => {
      expect(api.uploads).toHaveLength(1);
    });

    expect(api.uploads[0]).toBe("me.png");
    expect(
      await within(sheet).findByRole("button", { name: "Bild entfernen" }),
    ).toBeInTheDocument();
    expect(
      within(sheet).queryByTestId("avatar-preview"),
    ).not.toBeInTheDocument();
  });

  it("discards the preview on cancel", async () => {
    const api = mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.upload(
      within(sheet).getByLabelText("Bild auswählen"),
      pngFile(),
    );
    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Abbrechen" }),
    );

    expect(
      within(sheet).queryByTestId("avatar-preview"),
    ).not.toBeInTheDocument();
    expect(api.uploads).toHaveLength(0);
  });

  it("returns focus to the choose control after cancel and after a rejected pick", async () => {
    mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();
    const choose = (): HTMLElement =>
      within(sheet).getByLabelText("Bild auswählen");

    await userEvent.upload(choose(), pngFile());
    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Abbrechen" }),
    );

    expect(choose()).toHaveFocus();

    await userEvent.upload(choose(), pngFile("big.png", MAX_BYTES + 1));
    await within(sheet).findByRole("alert");

    expect(choose()).toHaveFocus();
  });

  it("returns focus to the choose control after a successful upload", async () => {
    mockAvatarApi();
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.upload(
      within(sheet).getByLabelText("Bild auswählen"),
      pngFile(),
    );
    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Hochladen" }),
    );

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Bild auswählen")).toHaveFocus();
    });
  });

  it("shows the server 422 message and keeps the preview for a retry", async () => {
    mockAvatarApi();
    server.use(
      http.post("/api/v1/profile/avatar", () =>
        HttpResponse.json(
          {
            message: "Das Bild konnte nicht verarbeitet werden.",
            errors: { avatar: ["Das Bild konnte nicht verarbeitet werden."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.upload(
      within(sheet).getByLabelText("Bild auswählen"),
      pngFile(),
    );
    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Hochladen" }),
    );

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "Das Bild konnte nicht verarbeitet werden.",
    );
    expect(within(sheet).getByTestId("avatar-preview")).toBeInTheDocument();
  });

  it("removes the picture", async () => {
    const api = mockAvatarApi("/api/v1/users/1/avatar?v=abc");
    renderRoute("/");
    const sheet = await openProfile();

    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Bild entfernen" }),
    );

    await waitFor(() => {
      expect(api.removed()).toBe(1);
    });
    await waitFor(() => {
      expect(
        within(sheet).queryByRole("button", { name: "Bild entfernen" }),
      ).not.toBeInTheDocument();
    });

    await waitFor(() => {
      expect(within(sheet).getByLabelText("Bild auswählen")).toHaveFocus();
    });
  });

  it("shows the picture in the header", async () => {
    mockAvatarApi("/api/v1/users/1/avatar?v=abc");
    renderRoute("/");
    const trigger = await screen.findByRole("button", {
      name: "Profil öffnen",
    });

    await waitFor(() => {
      expect(within(trigger).getByTestId("avatar-image")).toHaveAttribute(
        "src",
        "/api/v1/users/1/avatar?v=abc",
      );
    });
  });
});
