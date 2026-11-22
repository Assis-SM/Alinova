import { getTranslations } from "next-intl/server";

import { MfaChallengeForm } from "@/components/auth/mfa-challenge-form";
import { MfaEnrolForm } from "@/components/auth/mfa-enrol-form";
import { redirect } from "@/i18n/navigation";
import { getSession } from "@/lib/session";

type MfaPageProps = {
  params: Promise<{ locale: string }>;
};

/**
 * The second-factor screen (D-15).
 *
 * One URL, two states, decided on the server: a user who has not enrolled sees
 * enrolment (a challenge would be unsolvable without a secret), and a user who
 * has sees the challenge. Anyone whose session already satisfied MFA — or who
 * never owed one — has no business here and is sent to the dashboard.
 */
export default async function MfaPage({ params }: MfaPageProps) {
  const { locale } = await params;
  const session = await getSession();

  if (session === null) {
    redirect({ href: "/entrar", locale });
    return null;
  }

  if (!session.mfaRequired) {
    redirect({ href: "/painel", locale });
    return null;
  }

  const t = await getTranslations("common");

  return (
    <main className="flex min-h-screen flex-col items-center justify-center px-lg">
      <div className="mb-2xl flex w-full max-w-[420px] flex-col items-start gap-md">
        <span aria-hidden="true" className="block h-0.5 w-10 rounded-full bg-accent" />
        <span className="font-display text-display leading-display font-semibold tracking-display text-text">
          {t("brand")}
        </span>
      </div>

      <section className="flex w-full max-w-[420px] flex-col rounded-md border border-border bg-surface p-xl">
        {session.mfaEnrolled ? <MfaChallengeForm /> : <MfaEnrolForm />}
      </section>
    </main>
  );
}
