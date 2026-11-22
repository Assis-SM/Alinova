"use client";

import { useTranslations } from "next-intl";
import { useState } from "react";

import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { useRouter } from "@/i18n/navigation";
import { ApiError, apiFetch } from "@/lib/api";

/**
 * Solving the second factor for this session.
 *
 * Two entry points, one endpoint: six digits from the authenticator app, or a
 * backup code when the phone is gone. The backend distinguishes them by which
 * field arrives, so this form only decides which field to send.
 */
export function MfaChallengeForm() {
  const t = useTranslations("auth.mfa");
  const router = useRouter();

  const [mode, setMode] = useState<"totp" | "backup">("totp");
  const [value, setValue] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const errorId = "mfa-challenge-error";

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setPending(true);

    try {
      await apiFetch<{ mfa_satisfied: boolean }>("/api/v1/mfa/challenge", {
        method: "POST",
        body: JSON.stringify(
          mode === "totp" ? { code: value } : { backup_code: value },
        ),
      });

      // The session is now satisfied: the shell can render.
      router.replace("/painel");
      router.refresh();
    } catch (caught) {
      if (caught instanceof ApiError && caught.status === 429) {
        setError(t("error_locked"));
      } else {
        setError(t("error_invalid"));
      }
    } finally {
      setPending(false);
    }
  }

  function switchMode() {
    setMode(mode === "totp" ? "backup" : "totp");
    setValue("");
    setError(null);
  }

  return (
    <form noValidate onSubmit={submit} className="flex flex-col gap-lg">
      <header className="flex flex-col gap-sm">
        <h1 className="text-heading leading-heading font-semibold text-text">
          {t("challenge_heading")}
        </h1>
        <p className="text-body-compact leading-compact text-text-muted">
          {t("challenge_body")}
        </p>
      </header>

      <Field className="gap-sm">
        <FieldLabel
          htmlFor="mfa-code"
          className="text-label leading-label font-semibold tracking-label text-text"
        >
          {mode === "totp" ? t("code_label") : t("backup_label")}
        </FieldLabel>
        <Input
          id="mfa-code"
          name="mfa-code"
          value={value}
          onChange={(event) => setValue(event.target.value)}
          inputMode={mode === "totp" ? "numeric" : "text"}
          autoComplete="one-time-code"
          autoFocus
          maxLength={mode === "totp" ? 6 : 11}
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
        disabled={pending || value.length === 0}
        className="h-11 rounded-sm bg-accent text-label font-semibold text-on-accent hover:bg-accent/90"
      >
        {pending ? t("submitting") : t("submit")}
      </Button>

      <button
        type="button"
        onClick={switchMode}
        className="text-center text-body-compact leading-compact text-accent underline-offset-4 hover:underline"
      >
        {mode === "totp" ? t("use_backup") : t("use_totp")}
      </button>
    </form>
  );
}
