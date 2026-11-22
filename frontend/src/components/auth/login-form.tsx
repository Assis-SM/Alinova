"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { Loader2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { useMemo, useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { useRouter } from "@/i18n/navigation";
import { ApiError, apiFetch, type LoginResponse } from "@/lib/api";

/**
 * The backend answers with a catalogue key in `code`, never a sentence, so the
 * form maps the key to copy instead of rendering whatever the server sent.
 */
const INVALID_CREDENTIALS = "auth.login.error_invalid";
const LOCKED_ACCOUNT = "auth.login.error_locked";

type LoginValues = {
  email: string;
  password: string;
};

type FormError = {
  key: "error_invalid" | "error_locked" | "error_generic";
  correlationId?: string;
};

export function LoginForm() {
  const t = useTranslations("auth.login");
  const router = useRouter();

  const [formError, setFormError] = useState<FormError | null>(null);

  const schema = useMemo(
    () =>
      z.object({
        email: z
          .string()
          .min(1, t("error_email_required"))
          .email(t("error_email_required")),
        password: z.string().min(1, t("error_password_required")),
      }),
    [t],
  );

  const form = useForm<LoginValues>({
    resolver: zodResolver(schema),
    defaultValues: { email: "", password: "" },
  });

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = form;

  const emailErrorId = "auth-login-email-error";
  const passwordErrorId = "auth-login-password-error";
  const formErrorId = "auth-login-form-error";

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null);

    try {
      const result = await apiFetch<LoginResponse>("/api/v1/auth/login", {
        method: "POST",
        body: JSON.stringify(values),
      });

      // An administrator who owes a second factor goes to the challenge, not to
      // a dashboard whose every API call would answer 409 (D-15).
      router.push(result.mfa?.required ? "/mfa" : "/painel");
      // The destination reads the session on the server; without a refresh the
      // router would serve the pre-login render.
      router.refresh();
    } catch (error) {
      if (!(error instanceof ApiError)) {
        setFormError({ key: "error_generic" });
        return;
      }

      const key: FormError["key"] =
        error.code === LOCKED_ACCOUNT
          ? "error_locked"
          : error.code === INVALID_CREDENTIALS || error.status === 401
            ? "error_invalid"
            : "error_generic";

      setFormError({ key, correlationId: error.correlationId ?? undefined });
    }
  });

  return (
    <form noValidate onSubmit={onSubmit} className="flex flex-col gap-lg">
      {formError ? (
        <Alert
          id={formErrorId}
          variant="destructive"
          className="rounded-sm border-danger text-body-compact leading-compact text-danger"
        >
          <AlertDescription>
            {t(formError.key, { correlationId: formError.correlationId ?? "" })}
          </AlertDescription>
        </Alert>
      ) : null}

      <Field className="gap-sm">
        <FieldLabel
          htmlFor="email"
          className="text-label leading-label font-semibold tracking-label text-text"
        >
          {t("email_label")}
        </FieldLabel>
        <Input
          id="email"
          type="email"
          autoComplete="username"
          inputMode="email"
          aria-invalid={errors.email ? true : undefined}
          aria-describedby={errors.email ? emailErrorId : undefined}
          className="h-11 rounded-sm border-control bg-canvas px-md text-body text-text placeholder:text-text-muted"
          {...register("email")}
        />
        {errors.email ? (
          <FieldError id={emailErrorId} className="text-danger">
            {errors.email.message}
          </FieldError>
        ) : null}
      </Field>

      <Field className="gap-sm">
        <FieldLabel
          htmlFor="password"
          className="text-label leading-label font-semibold tracking-label text-text"
        >
          {t("password_label")}
        </FieldLabel>
        <Input
          id="password"
          type="password"
          autoComplete="current-password"
          aria-invalid={errors.password ? true : undefined}
          aria-describedby={errors.password ? passwordErrorId : undefined}
          className="h-11 rounded-sm border-control bg-canvas px-md text-body text-text placeholder:text-text-muted"
          {...register("password")}
        />
        {errors.password ? (
          <FieldError id={passwordErrorId} className="text-danger">
            {errors.password.message}
          </FieldError>
        ) : null}
      </Field>

      <Button
        type="submit"
        disabled={isSubmitting}
        className="h-11 rounded-sm bg-accent text-label font-semibold text-on-accent hover:bg-accent/90"
      >
        {isSubmitting ? (
          <>
            <Loader2 aria-hidden="true" className="size-4 animate-spin" />
            {t("submitting")}
          </>
        ) : (
          t("submit")
        )}
      </Button>
    </form>
  );
}
