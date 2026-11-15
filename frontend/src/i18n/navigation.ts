import { createNavigation } from "next-intl/navigation";
import { routing } from "./routing";

/**
 * Locale-aware navigation. Import `Link`/`redirect`/`useRouter` from here,
 * never from `next/link` or `next/navigation`, or the locale prefix is lost.
 */
export const { Link, redirect, usePathname, useRouter, getPathname } =
  createNavigation(routing);
