import { useState, type ChangeEvent } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import {
  AVATAR_MAX_MEGABYTES,
  checkAvatarFile,
} from "@/features/settings/avatarFile";
import { useRemoveAvatar, useUploadAvatar } from "@/features/settings/queries";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

export interface AvatarPicker {
  readonly picked: File | null;
  readonly problem: string | null;
  /** Changing key resets the native input so the same file can be picked again. */
  readonly inputKey: number;
  readonly uploading: boolean;
  readonly removing: boolean;
  readonly onPick: (event: ChangeEvent<HTMLInputElement>) => void;
  readonly onUpload: () => void;
  readonly onRemove: () => void;
  readonly onCancel: () => void;
}

/** State and actions of the profile picture section: client pre-check, upload, remove, server errors. */
export function useAvatarPicker(): AvatarPicker {
  const { t } = useTranslation();
  const upload = useUploadAvatar();
  const remove = useRemoveAvatar();
  const [picked, setPicked] = useState<File | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [inputKey, setInputKey] = useState(0);

  const onCancel = (): void => {
    setPicked(null);
    setProblem(null);
    setInputKey((key) => key + 1);
  };

  const onPick = (event: ChangeEvent<HTMLInputElement>): void => {
    const file = event.target.files?.item(0);
    if (file === null || file === undefined) {
      return;
    }

    const invalid = checkAvatarFile(file);
    if (invalid !== null) {
      setProblem(
        invalid === "type"
          ? t("avatar.errors.type")
          : t("avatar.errors.size", { megabytes: AVATAR_MAX_MEGABYTES }),
      );
      setInputKey((key) => key + 1);

      return;
    }

    setProblem(null);
    setPicked(file);
  };

  const onUpload = (): void => {
    if (picked === null) {
      return;
    }
    upload.mutate(picked, {
      onSuccess: () => {
        onCancel();
        toast.success(t("avatar.saved"));
      },
      onError: (error) => {
        setProblem(
          readValidationErrors(error)?.["avatar"]?.join(" ") ??
            t("errors.generic"),
        );
      },
    });
  };

  const onRemove = (): void => {
    remove.mutate(undefined, {
      onSuccess: () => {
        setProblem(null);
        // The remove button is gone now; remounting the input returns focus to the choose control.
        setInputKey((key) => key + 1);
        toast.success(t("avatar.removed"));
      },
      onError: () => {
        setProblem(t("errors.generic"));
      },
    });
  };

  return {
    picked,
    problem,
    inputKey,
    uploading: upload.isPending,
    removing: remove.isPending,
    onPick,
    onUpload,
    onRemove,
    onCancel,
  };
}
