import type { JSX } from "react";
import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import {
  useFriendLink,
  useFriendQr,
  useRegenerateFriendLink,
} from "@/features/friendship/queries";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { drawQr } from "@/lib/qr";

const QR_SIZE_CLASS = "size-48";

function QrImage({ url }: { readonly url: string }): JSX.Element {
  const { t } = useTranslation();
  const [image, setImage] = useState<string | null>(null);

  useEffect(() => {
    let current = true;
    drawQr(url)
      .then((dataUrl) => {
        if (current) {
          setImage(dataUrl);
        }
      })
      .catch(() => {
        if (current) {
          setImage(null);
        }
      });

    return () => {
      current = false;
    };
  }, [url]);

  if (image === null) {
    return (
      <Skeleton
        className={`${QR_SIZE_CLASS} motion-reduce:animate-none`}
        role="status"
        aria-label={t("common.loading")}
      />
    );
  }

  return (
    <img
      src={image}
      alt={t("friendship.add.qrAlt")}
      className={`${QR_SIZE_CLASS} rounded-lg bg-white p-2`}
    />
  );
}

function LoadError({ onRetry }: { readonly onRetry: () => void }): JSX.Element {
  const { t } = useTranslation();

  return (
    <div role="alert" className="flex flex-col items-start gap-2 text-sm">
      <p>{t("friendship.add.loadError")}</p>
      <Button variant="outline" className="min-h-11" onClick={onRetry}>
        {t("common.retry")}
      </Button>
    </div>
  );
}

function ShareButton({ link }: { readonly link: string }): JSX.Element {
  const { t } = useTranslation();
  const canShare = typeof navigator.share === "function";

  const share = async (): Promise<void> => {
    try {
      await navigator.share({ url: link, text: t("friendship.add.shareText") });
    } catch (error) {
      // The user closing the share sheet is not an error.
      if (!(error instanceof DOMException && error.name === "AbortError")) {
        toast.error(t("errors.generic"));
      }
    }
  };

  const copy = async (): Promise<void> => {
    try {
      await navigator.clipboard.writeText(link);
      toast.success(t("friendship.add.copied"));
    } catch {
      toast.error(t("friendship.add.copyFailed"));
    }
  };

  return (
    <Button
      className="min-h-11"
      onClick={() => {
        void (canShare ? share() : copy());
      }}
    >
      {canShare ? t("friendship.add.share") : t("friendship.add.copy")}
    </Button>
  );
}

function RegenerateDialog({
  open,
  onClose,
}: {
  readonly open: boolean;
  readonly onClose: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const regenerate = useRegenerateFriendLink();

  const confirm = async (): Promise<void> => {
    try {
      await regenerate.mutateAsync();
      toast.success(t("friendship.add.regenerated"));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <Dialog open={open} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("friendship.add.regenerateTitle")}</DialogTitle>
          <DialogDescription>
            {t("friendship.add.regenerateDescription")}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" onClick={onClose}>
            {t("friendship.add.regenerateCancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            pending={regenerate.isPending}
            onClick={() => {
              void confirm();
            }}
          >
            {t("friendship.add.regenerateConfirm")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/** `/friends/add`: my QR code and plain link to show or share, and regenerate. */
export function AddFriendPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("friendship.add.title"), t("app.name"));
  const qr = useFriendQr();
  const link = useFriendLink();
  const [confirming, setConfirming] = useState(false);

  if (qr.isError || link.isError) {
    return (
      <div className="max-w-2xl">
        <LoadError
          onRetry={() => {
            void qr.refetch();
            void link.refetch();
          }}
        />
      </div>
    );
  }

  return (
    <div className="flex max-w-2xl flex-col items-center gap-5 sm:items-start">
      <p className="text-sm text-muted-foreground">
        {t("friendship.add.intro")}
      </p>
      {qr.data === undefined ? (
        <Skeleton
          className={`${QR_SIZE_CLASS} motion-reduce:animate-none`}
          role="status"
          aria-label={t("common.loading")}
        />
      ) : (
        <QrImage url={qr.data.url} />
      )}
      {link.data === undefined ? (
        <Skeleton className="h-11 w-full motion-reduce:animate-none" />
      ) : (
        <>
          <p className="flex w-full flex-col gap-1 text-sm">
            <span className="text-muted-foreground">
              {t("friendship.add.linkLabel")}
            </span>
            <span className="font-mono break-all">{link.data}</span>
          </p>
          <ShareButton link={link.data} />
        </>
      )}
      <Button
        variant="ghost"
        className="min-h-11 text-muted-foreground"
        onClick={() => {
          setConfirming(true);
        }}
      >
        {t("friendship.add.regenerate")}
      </Button>
      <RegenerateDialog
        open={confirming}
        onClose={() => {
          setConfirming(false);
        }}
      />
    </div>
  );
}
