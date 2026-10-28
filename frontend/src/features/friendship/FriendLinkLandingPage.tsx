import type { JSX } from "react";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Link, useParams, useSearchParams } from "react-router";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import {
  isLinkMissing,
  isQrRejected,
  redeemFriendQr,
  sendFriendRequest,
  tokenRejection,
  type FriendUser,
  type QrProof,
} from "@/features/friendship/api";
import { useFriendLinkOwner } from "@/features/friendship/queries";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

/** The `e` and `c` query values of a scanned QR, or `null` for a plain link. */
function qrProofFrom(params: URLSearchParams): QrProof | null {
  const code = params.get("c");
  const expires = Number(params.get("e"));

  return code !== null && code !== "" && Number.isSafeInteger(expires)
    ? { e: expires, c: code }
    : null;
}

/** A scanned code opens the request first; an invalid or expired one falls back to a plain request. */
async function send(token: string, proof: QrProof | null): Promise<void> {
  if (proof === null) {
    await sendFriendRequest(token);

    return;
  }

  try {
    await redeemFriendQr(token, proof);
  } catch (error) {
    if (!isQrRejected(error)) {
      throw error;
    }

    await sendFriendRequest(token);
  }
}

interface ConfirmProps {
  readonly owner: FriendUser;
  readonly token: string;
  readonly proof: QrProof | null;
}

function Confirm({ owner, token, proof }: ConfirmProps): JSX.Element {
  const { t } = useTranslation();
  const [pending, setPending] = useState(false);
  const [done, setDone] = useState(false);
  const [refusal, setRefusal] = useState<string | null>(null);

  const submit = async (): Promise<void> => {
    setPending(true);
    setRefusal(null);

    try {
      await send(token, proof);
      setDone(true);
    } catch (error) {
      const reason = tokenRejection(error);

      if (reason === null) {
        toast.error(t("errors.generic"));
      } else {
        setRefusal(reason);
      }
    } finally {
      setPending(false);
    }
  };

  if (done) {
    return (
      <>
        <p role="status">
          {t("friendship.landing.sent", { name: owner.username })}
        </p>
        <Button
          asChild
          variant="outline"
          className="min-h-11 self-start border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
        >
          <Link to="/friends">{t("friendship.landing.toFriends")}</Link>
        </Button>
      </>
    );
  }

  return (
    <>
      <p>{t("friendship.landing.question", { name: owner.username })}</p>
      {refusal === null ? null : (
        <p role="alert" className="text-sm text-destructive">
          {refusal}
        </p>
      )}
      <PendingButton
        variant="outline"
        className="min-h-11 self-start border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
        pending={pending}
        onClick={() => {
          void submit();
        }}
      >
        {t("friendship.landing.send")}
      </PendingButton>
    </>
  );
}

/** `/f/:token`: shows whose friend link was opened and sends the request after a confirm. */
export function FriendLinkLandingPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("friendship.landing.title"), t("app.name"));
  const { token = "" } = useParams();
  const [params] = useSearchParams();
  const owner = useFriendLinkOwner(token);

  let body: JSX.Element;

  if (owner.isPending) {
    body = (
      <div role="status" aria-label={t("common.loading")}>
        <Skeleton className="h-11 w-full motion-reduce:animate-none" />
      </div>
    );
  } else if (owner.isError) {
    const reason = tokenRejection(owner.error);
    body = (
      <div role="alert" className="flex flex-col items-start gap-3">
        <p>
          {isLinkMissing(owner.error)
            ? t("friendship.landing.invalid")
            : (reason ?? t("errors.generic"))}
        </p>
        {isLinkMissing(owner.error) || reason !== null ? null : (
          <Button
            variant="outline"
            className="min-h-11"
            onClick={() => {
              void owner.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        )}
      </div>
    );
  } else {
    body = (
      <Confirm owner={owner.data} token={token} proof={qrProofFrom(params)} />
    );
  }

  return (
    <section className="flex max-w-md flex-col gap-4">
      <h1 className="font-heading text-2xl font-medium tracking-tight">
        {t("friendship.landing.title")}
      </h1>
      {body}
    </section>
  );
}
