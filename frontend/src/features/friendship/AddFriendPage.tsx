import { ArrowsClockwiseIcon, ShareNetworkIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate, useSearchParams } from "react-router";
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import {
  useFriendLink,
  useFriendQr,
  useRegenerateFriendLink,
} from "@/features/friendship/queries";
import { QrScanner } from "@/features/friendship/scan/QrScanner";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { drawQr } from "@/lib/qr";

const QR_SIZE_CLASS = "size-44";
const OUTLINE_PRIMARY =
  "min-h-11 border-primary text-primary bg-transparent hover:bg-primary/10 active:bg-primary/20";

function QrSkeleton(): JSX.Element {
  const { t } = useTranslation();

  return (
    <div
      data-testid="qr-skeleton"
      role="status"
      aria-label={t("common.loading")}
      className="rounded-lg bg-ink-200 p-3"
    >
      <Skeleton
        className={`${QR_SIZE_CLASS} bg-ink-300 motion-reduce:animate-none`}
      />
    </div>
  );
}

function QrImage({ url }: { readonly url: string }): JSX.Element {
  const { t } = useTranslation();
  const [image, setImage] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  const [attempt, setAttempt] = useState(0);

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
          setFailed(true);
        }
      });

    return () => {
      current = false;
    };
  }, [url, attempt]);

  if (failed) {
    return (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>{t("friendship.add.qrError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => {
            setFailed(false);
            setAttempt((n) => n + 1);
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (image === null) {
    return <QrSkeleton />;
  }

  return (
    <div
      data-testid="qr-panel"
      className="rounded-lg bg-ink-200 p-3 glow-primary"
    >
      <img
        src={image}
        alt={t("friendship.add.qrAlt")}
        className={QR_SIZE_CLASS}
      />
    </div>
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
      variant="outline"
      className={OUTLINE_PRIMARY}
      onClick={() => {
        void (canShare ? share() : copy());
      }}
    >
      <ShareNetworkIcon aria-hidden="true" data-testid="share-icon" />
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

function MyCode(): JSX.Element {
  const { t } = useTranslation();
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
      {qr.data === undefined ? <QrSkeleton /> : <QrImage url={qr.data.url} />}
      {link.data === undefined ? (
        <Skeleton
          className="h-27 w-full motion-reduce:animate-none"
          role="status"
          aria-label={t("common.loading")}
        />
      ) : (
        <>
          <p className="flex w-full flex-col gap-1 text-sm">
            <span className="text-muted-foreground">
              {t("friendship.add.linkLabel")}
            </span>
            <span className="break-all">{link.data}</span>
          </p>
          <ShareButton link={link.data} />
        </>
      )}
      <Button
        variant="outline"
        className="min-h-11"
        onClick={() => {
          setConfirming(true);
        }}
      >
        <ArrowsClockwiseIcon aria-hidden="true" data-testid="regenerate-icon" />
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

/** `/friends/add`: my QR code and link to show or share, or scan a friend's code (`?tab=scan`). */
export function AddFriendPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("friendship.add.title"), t("app.name"));
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const tab = params.get("tab") === "scan" ? "scan" : "code";
  const openFriendPath = useCallback(
    (path: string) => {
      void navigate(path);
    },
    [navigate],
  );

  return (
    <Tabs
      value={tab}
      onValueChange={(value) => {
        setParams(value === "scan" ? { tab: "scan" } : {}, { replace: true });
      }}
      className="max-w-2xl gap-5"
    >
      <TabsList
        className="h-11 w-full sm:w-fit"
        aria-label={t("friendship.add.tabs.label")}
      >
        <TabsTrigger value="code" className="h-10 sm:px-6">
          {t("friendship.add.tabs.myCode")}
        </TabsTrigger>
        <TabsTrigger value="scan" className="h-10 sm:px-6">
          {t("friendship.add.tabs.scan")}
        </TabsTrigger>
      </TabsList>
      <TabsContent value="code">
        <MyCode />
      </TabsContent>
      <TabsContent value="scan">
        <QrScanner onFriendPath={openFriendPath} />
      </TabsContent>
    </Tabs>
  );
}
