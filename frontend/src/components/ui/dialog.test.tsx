import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/ui/dialog";
import { i18n } from "@/i18n";

function renderDialog({ footerClose }: { footerClose: boolean }): void {
  render(
    <Dialog>
      <DialogTrigger>Öffnen</DialogTrigger>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Konto archivieren</DialogTitle>
          <DialogDescription>Das Konto wird ausgeblendet.</DialogDescription>
        </DialogHeader>
        <DialogFooter showCloseButton={footerClose} />
      </DialogContent>
    </Dialog>,
  );
}

describe(Dialog, () => {
  it("is a labelled, described modal", async () => {
    const user = userEvent.setup();
    renderDialog({ footerClose: false });

    await user.click(screen.getByRole("button", { name: "Öffnen" }));

    expect(
      await screen.findByRole("dialog", { name: "Konto archivieren" }),
    ).toHaveAccessibleDescription("Das Konto wird ausgeblendet.");
  });

  it("closes on the translated close button and returns focus to the trigger", async () => {
    const user = userEvent.setup();
    renderDialog({ footerClose: false });
    await user.click(screen.getByRole("button", { name: "Öffnen" }));

    await user.click(await screen.findByRole("button", { name: "Schließen" }));

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Öffnen" })).toHaveFocus();
  });

  it("translates the footer close button", async () => {
    const user = userEvent.setup();
    renderDialog({ footerClose: true });
    await user.click(screen.getByRole("button", { name: "Öffnen" }));

    expect(
      await screen.findAllByRole("button", { name: "Schließen" }),
    ).toHaveLength(2);
  });

  it("translates the close buttons into English", async () => {
    await i18n.changeLanguage("en");
    const user = userEvent.setup();
    renderDialog({ footerClose: true });
    await user.click(screen.getByRole("button", { name: "Öffnen" }));

    expect(
      await screen.findAllByRole("button", { name: "Close" }),
    ).toHaveLength(2);
  });
});
