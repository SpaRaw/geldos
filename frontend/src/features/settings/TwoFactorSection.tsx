import { CaretRightIcon, ShieldCheckIcon } from "@phosphor-icons/react";
import { useQueryClient } from "@tanstack/react-query";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { Button } from "@/components/ui/button";
import { Dialog, DialogTrigger } from "@/components/ui/dialog";
import { PasswordStep } from "@/features/settings/PasswordStep";
import { TotpConfirmStep } from "@/features/settings/TotpConfirmStep";
import {
  disableTwoFactor,
  enableEmailTwoFactor,
  startTotpSetup,
  type TotpSetup,
} from "@/features/settings/api";
import { settingsKey, useSettings } from "@/features/settings/queries";

type Step =
  | { readonly kind: "idle" }
  | { readonly kind: "password"; readonly action: "totp" | "email" | "disable" }
  | { readonly kind: "confirm"; readonly setup: TotpSetup };

/** Profile sheet row: shows the 2FA state and opens the setup sheet on tap. */
export function TwoFactorSection(): JSX.Element {
  const { t } = useTranslation();
  const settings = useSettings();
  const [open, setOpen] = useState(false);

  if (settings.data === undefined) {
    return (
      <SectionPlaceholder
        isError={settings.isError}
        onRetry={settings.refetch}
      />
    );
  }

  const current = settings.data.two_factor;

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <button
          type="button"
          className="flex min-h-11 w-full items-center justify-between gap-3 rounded-md text-left text-sm outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
        >
          <span className="flex items-center gap-2">
            <ShieldCheckIcon
              aria-hidden="true"
              className="text-muted-foreground"
            />
            {t("settings.twoFactor.rowLabel")}
          </span>{" "}
          <span className="flex items-center gap-1 text-muted-foreground">
            {t(`settings.twoFactor.state.${current ?? "off"}`)}
            <CaretRightIcon aria-hidden="true" />
          </span>
        </button>
      </DialogTrigger>
      <BottomSheet title={t("settings.twoFactor.title")}>
        {/* Mounted only while open, so the TOTP secret is dropped on close. */}
        <TwoFactorSetup
          current={current}
          onClose={() => {
            setOpen(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}

interface TwoFactorSetupProps {
  readonly current: "totp" | "email" | null;
  readonly onClose: () => void;
}

/** Runs the enable (TOTP or email) and disable flows. Closes the sheet once the state changed. */
function TwoFactorSetup({
  current,
  onClose,
}: TwoFactorSetupProps): JSX.Element {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [step, setStep] = useState<Step>({ kind: "idle" });

  const idle = (): void => {
    setStep({ kind: "idle" });
  };
  const refresh = async (disabled: boolean): Promise<void> => {
    await queryClient.invalidateQueries({ queryKey: settingsKey });
    toast.success(
      t(
        disabled
          ? "settings.twoFactor.disabledToast"
          : "settings.twoFactor.enabledToast",
      ),
    );
    onClose();
  };

  if (step.kind === "confirm") {
    return (
      <TotpConfirmStep
        setup={step.setup}
        onDone={async () => refresh(false)}
        onCancel={idle}
      />
    );
  }

  if (step.kind === "password") {
    const { action } = step;

    return (
      <PasswordStep
        submitLabel={t(
          action === "disable"
            ? "settings.twoFactor.disable"
            : "settings.twoFactor.next",
        )}
        onCancel={idle}
        onSubmit={async (password) => {
          if (action === "totp") {
            setStep({
              kind: "confirm",
              setup: await startTotpSetup(password),
            });
          } else if (action === "email") {
            await enableEmailTwoFactor(password);
            await refresh(false);
          } else {
            await disableTwoFactor(password);
            await refresh(true);
          }
        }}
      />
    );
  }

  return (
    <Idle
      current={current}
      onStart={(action) => {
        setStep({ kind: "password", action });
      }}
    />
  );
}

interface IdleProps {
  readonly current: "totp" | "email" | null;
  readonly onStart: (action: "totp" | "email" | "disable") => void;
}

function Idle({ current, onStart }: IdleProps): JSX.Element {
  const { t } = useTranslation();

  if (current === null) {
    return (
      <>
        <p aria-live="polite">{t("settings.twoFactor.statusOff")}</p>
        <div className="flex flex-col gap-2 sm:flex-row">
          <Button
            variant="outline"
            className="min-h-11"
            onClick={() => {
              onStart("totp");
            }}
          >
            {t("settings.twoFactor.enableTotp")}
          </Button>
          <Button
            variant="outline"
            className="min-h-11"
            onClick={() => {
              onStart("email");
            }}
          >
            {t("settings.twoFactor.enableEmail")}
          </Button>
        </div>
      </>
    );
  }

  return (
    <>
      <p aria-live="polite">
        {t("settings.twoFactor.statusOn", {
          method: t(`settings.twoFactor.${current}`),
        })}
      </p>
      <Button
        variant="outline"
        className="min-h-11 self-start"
        onClick={() => {
          onStart("disable");
        }}
      >
        {t("settings.twoFactor.disable")}
      </Button>
    </>
  );
}

interface SectionPlaceholderProps {
  readonly isError: boolean;
  readonly onRetry: () => unknown;
}

/** Skeleton while the settings load, an alert with a retry when they fail. */
function SectionPlaceholder({
  isError,
  onRetry,
}: SectionPlaceholderProps): JSX.Element {
  const { t } = useTranslation();

  if (isError) {
    return (
      <div className="flex flex-col items-start gap-2 text-sm">
        <p role="alert">{t("settings.loadFailed")}</p>
        <Button
          className="min-h-11"
          onClick={() => {
            void onRetry();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <div
      role="status"
      aria-label={t("common.loading")}
      className="flex animate-pulse flex-col gap-2 motion-reduce:animate-none"
    >
      <div className="h-3.5 w-1/3 rounded-md bg-muted/40" />
      <div className="h-5 w-2/3 rounded-md bg-muted/40" />
      <div className="min-h-11 w-40 rounded-lg bg-muted/40" />
    </div>
  );
}
