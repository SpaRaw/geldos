import { useEffect, useRef, type ChangeEvent, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Avatar } from "@/components/Avatar";
import { Button } from "@/components/ui/button";
import { useCurrentUser } from "@/features/identity/queries";
import { AvatarPreview } from "@/features/settings/AvatarPreview";
import {
  AVATAR_MAX_MEGABYTES,
  AVATAR_TYPES,
} from "@/features/settings/avatarFile";
import { useAvatarPicker } from "@/features/settings/useAvatarPicker";

interface PickControlsProps {
  readonly hasPicture: boolean;
  readonly busy: boolean;
  readonly inputKey: number;
  readonly onPick: (event: ChangeEvent<HTMLInputElement>) => void;
  readonly onRemove: () => void;
}

/** File input (camera or gallery on phones) styled as a 44 px button, plus remove. */
function PickControls({
  hasPicture,
  busy,
  inputKey,
  onPick,
  onRemove,
}: PickControlsProps): JSX.Element {
  const { t } = useTranslation();
  const inputRef = useRef<HTMLInputElement>(null);

  // The key only changes after cancel, a finished upload or a rejected pick: the focused control is gone, so
  // keyboard and screen reader users land on the choose control again.
  useEffect(() => {
    if (inputKey > 0) {
      inputRef.current?.focus();
    }
  }, [inputKey]);

  return (
    <>
      <label className="relative inline-flex min-h-11 cursor-pointer items-center rounded-md border border-primary px-4 text-sm text-brand-300 focus-within:ring-2 focus-within:ring-ring">
        {t("avatar.choose")}
        <input
          key={inputKey}
          ref={inputRef}
          type="file"
          accept={AVATAR_TYPES.join(",")}
          className="absolute inset-0 cursor-pointer opacity-0"
          disabled={busy}
          onChange={onPick}
        />
      </label>
      {hasPicture ? (
        <Button
          type="button"
          variant="ghost"
          className="min-h-11 text-muted-foreground"
          disabled={busy}
          onClick={onRemove}
        >
          {t("avatar.remove")}
        </Button>
      ) : null}
    </>
  );
}

interface PreviewControlsProps {
  readonly uploading: boolean;
  readonly onUpload: () => void;
  readonly onCancel: () => void;
}

function PreviewControls({
  uploading,
  onUpload,
  onCancel,
}: PreviewControlsProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <>
      <Button
        type="button"
        variant="outline"
        className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20"
        disabled={uploading}
        aria-busy={uploading}
        onClick={onUpload}
      >
        {t("avatar.upload")}
      </Button>
      <Button
        type="button"
        variant="ghost"
        className="min-h-11 text-muted-foreground"
        disabled={uploading}
        onClick={onCancel}
      >
        {t("avatar.cancel")}
      </Button>
    </>
  );
}

/** Pick, preview, upload and remove the profile picture. */
export function AvatarSection(): JSX.Element {
  const { t } = useTranslation();
  const user = useCurrentUser().data;
  const picker = useAvatarPicker();
  const { picked } = picker;

  return (
    <div className="flex flex-col gap-2">
      <span className="text-xs tracking-widest text-muted-foreground uppercase">
        {t("avatar.title")}
      </span>
      <div className="flex items-center gap-3">
        {picked === null ? (
          <Avatar
            name={user?.username ?? ""}
            src={user?.avatar_url}
            className="size-16 text-xl"
          />
        ) : (
          <AvatarPreview file={picked} className="size-16" />
        )}
        <div className="flex flex-wrap gap-2">
          {picked === null ? (
            <PickControls
              hasPicture={typeof user?.avatar_url === "string"}
              busy={picker.removing}
              inputKey={picker.inputKey}
              onPick={picker.onPick}
              onRemove={picker.onRemove}
            />
          ) : (
            <PreviewControls
              uploading={picker.uploading}
              onUpload={picker.onUpload}
              onCancel={picker.onCancel}
            />
          )}
        </div>
      </div>
      <p className="text-sm text-muted-foreground">
        {t("avatar.hint", { megabytes: AVATAR_MAX_MEGABYTES })}
      </p>
      <div aria-live="polite" className="min-h-5">
        {picker.problem === null ? null : (
          <p role="alert" className="text-sm text-destructive">
            {picker.problem}
          </p>
        )}
      </div>
    </div>
  );
}
