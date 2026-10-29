import { useQueryClient } from "@tanstack/react-query";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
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

/** Settings block: shows the 2FA state and runs the enable (TOTP or email) and disable flows. */
export function TwoFactorSection(): JSX.Element {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const settings = useSettings();
  const [step, setStep] = useState<Step>({ kind: "idle" });

  if (settings.data === undefined) {
    return (
      <SectionPlaceholder
        isError={settings.isError}
        onRetry={settings.refetch}
      />
    );
  }

  const current = settings.data.two_factor;
  const idle = (): void => {
    setStep({ kind: "idle" });
  };
  const refresh = async (): Promise<void> => {
    await queryClient.invalidateQueries({ queryKey: settingsKey });
    idle();
  };

  const renderStep = (): JSX.Element => {
    if (step.kind === "confirm") {
      return (
        <TotpConfirmStep setup={step.setup} onDone={refresh} onCancel={idle} />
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
              await refresh();
            } else {
              await disableTwoFactor(password);
              await refresh();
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
  };

  return (
    <section className="flex flex-col gap-2 text-sm">
      <h2 className="text-xs tracking-widest text-muted-foreground uppercase">
        {t("settings.twoFactor.title")}
      </h2>
      {renderStep()}
    </section>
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
