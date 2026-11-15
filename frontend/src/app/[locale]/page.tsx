import { redirect } from "@/i18n/navigation";

type LocaleIndexProps = {
  params: Promise<{ locale: string }>;
};

/**
 * No marketing page in Phase 1: the product root is the signed-in area, and the
 * session gate on /painel decides whether the visitor stays or signs in.
 */
export default async function LocaleIndex({ params }: LocaleIndexProps) {
  const { locale } = await params;
  redirect({ href: "/painel", locale });
}
