"use client";

import { Loader2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { QRCodeSVG } from "qrcode.react";
import { useCallback, useEffect, useState } from "react";

import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { useRouter } from "@/i18n/navigation";
import { ApiError, apiFetch } from "@/lib/api";

type Enrolment = { secret: string; otpauth_uri: string };

/**
 * Enrolment (D-15): scan, prove, then read the recovery codes once.
 *
 * The order is deliberate. The secret is fetched first but MFA stays off; only
 * a code that verifies flips it on (server-side). The backup codes then appear
 * exactly once — there is no endpoint to read them again, by design.
 */
export function MfaEnrolForm() {
  const t = useTranslations("auth.mfa");
  const router = useRouter();

  const [enrolment, setEnrolment] = useState<Enrolment | null>(null);
  const [code, setCode] = useState("");
  const [backupCodes, setBackupCodes] = useState<string[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const [loading, setLoading] = useState(true);

  const errorId = "mfa-enrol-error";

  useEffect(() => {
    let cancelled = false;

    async function start() {
      try {
        const data = await apiFetch<Enrolment>("/api/v1/mfa/enrol", {
          method: "POST",
        });

        if (!cancelled) {
          setEnrolment(data);
        }
      } catch {
        if (!cancelled) {
          setError(t("error_loading"));
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    void start();

    return () => {
      cancelled = true;
    };
  }, [t]);

  const confirm = useCallback(
    async (event: React.FormEvent<HTMLFormElement>) => {
      event.preventDefault();
      setError(null);
      setPending(true);

      try {
        const data = await apiFetch<{ backup_codes: string[] }>(
          "/api/v1/mfa/confirm",
          { method: "POST", body: JSON.stringify({ code }) },
        );

        setBackupCodes(data.backup_codes);
      } catch (caught) {
        setError(
          caught instanceof ApiError && caught.status === 429
            ? t("error_locked")
            : t("error_invalid"),
        );
      } finally {
        setPending(false);
      }
    },
    [code, t],
  );

  function download() {
    if (backupCodes === null) {
      return;
    }

    const body = `${t("backup_codes_heading")}\n\n${backupCodes.join("\n")}\n`;
    const blob = new Blob([body], { type: "text/plain;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement("a");

    anchor.href = url;
    anchor.download = "alinova-codigos-de-backup.txt";
    anchor.click();
    URL.revokeObjectURL(url);
  }

  if (backupCodes !== null) {
    return (
      <div className="flex flex-col gap-lg">
        <header className="flex flex-col gap-sm">
          <h1 className="text-heading leading-heading font-semibold text-text">
            {t("backup_codes_heading")}
          </h1>
          <p className="text-body-compact leading-compact text-text-muted">
            {t("backup_codes_body")}
          </p>
        </header>

        <ul className="grid grid-cols-2 gap-sm rounded-sm border border-border p-md">
          {backupCodes.map((backupCode) => (
            <li
              key={backupCode}
              className="font-mono text-body-compact tracking-label text-text tabular-nums"
            >
              {backupCode}
            </li>
          ))}
        </ul>

        <div className="flex flex-col gap-sm">
          <Button
            type="button"
            variant="outline"
            onClick={download}
            className="h-11 rounded-sm border-control text-label font-semibold text-text"
          >
            {t("download")}
          </Button>
          <Button
            type="button"
            onClick={() => {
              router.replace("/painel");
              router.refresh();
            }}
            className="h-11 rounded-sm bg-accent text-label font-semibold text-on-accent hover:bg-accent/90"
          >
            {t("done")}
          </Button>
        </div>
      </div>
    );
  }

  return (
    <form noValidate onSubmit={confirm} className="flex flex-col gap-lg">
      <header className="flex flex-col gap-sm">
        <h1 className="text-heading leading-heading font-semibold text-text">
          {t("title")}
        </h1>
        <p className="text-body-compact leading-compact text-text-muted">
          {t("body")}
        </p>
      </header>

      {loading ? (
        <div className="flex items-center justify-center rounded-sm border border-border py-2xl">
          <Loader2 aria-hidden="true" className="size-5 animate-spin text-text-muted" />
        </div>
      ) : null}

      {enrolment ? (
        <div className="flex flex-col items-center gap-sm">
          {/*
            A QR code is read by a camera: it must stay dark-on-light to scan,
            which is the one place the palette deliberately steps aside.
          */}
          <div className="rounded-sm bg-white p-md">
            <QRCodeSVG value={enrolment.otpauth_uri} size={168} level="M" />
          </div>
          <p className="text-body-compact leading-compact text-text-muted">
            {t("qr_hint")}
          </p>
          <p className="text-body-compact leading-compact text-text-muted">
            {t("manual_key")}:{" "}
            <span className="font-mono text-text">{enrolment.secret}</span>
          </p>
        </div>
      ) : null}

      <Field className="gap-sm">
        <FieldLabel
          htmlFor="mfa-confirm-code"
          className="text-label leading-label font-semibold tracking-label text-text"
        >
          {t("code_label")}
        </FieldLabel>
        <Input
          id="mfa-confirm-code"
          name="mfa-confirm-code"
          value={code}
          onChange={(event) => setCode(event.target.value)}
          inputMode="numeric"
          autoComplete="one-time-code"
          maxLength={6}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? errorId : undefined}
          className="h-11 rounded-sm border-control bg-canvas px-md text-heading tracking-[0.18em] text-text tabular-nums"
        />
        {error ? (
          <FieldError id={errorId} className="text-danger">
            {error}
          </FieldError>
        ) : null}
      </Field>

      <Button
        type="submit"
        disabled={pending || code.length !== 6 || enrolment === null}
        className="h-11 rounded-sm bg-accent text-label font-semibold text-on-accent hover:bg-accent/90"
      >
        {pending ? t("submitting") : t("submit")}
      </Button>
    </form>
  );
}
