import { readFileSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * End-to-end proof of the seam this phase exists for: a real browser, the real
 * Next server, the real Laravel API and a real cookie session.
 *
 * Credentials come from a gitignored file written by the provisioning step, so
 * no password is committed and the same spec runs locally and in CI (where the
 * file is produced by the pipeline).
 */
const CREDENTIALS_FILE = path.resolve(
  process.cwd(),
  "../.tmp/e2e-creds.env",
);

function loadCredentials(): { email: string; password: string } | null {
  try {
    const raw = readFileSync(CREDENTIALS_FILE, "utf8");
    const entries = raw
      .split("\n")
      .map((line) => line.trim())
      .filter((line) => line.length > 0 && !line.startsWith("#"))
      .map((line) => {
        const index = line.indexOf("=");
        return [line.slice(0, index), line.slice(index + 1)] as const;
      });

    const map = new Map(entries);
    const email = map.get("E2E_EMAIL");
    const password = map.get("E2E_PASSWORD");

    return email && password ? { email, password } : null;
  } catch {
    return null;
  }
}

const credentials = loadCredentials();

test.describe("sign-in", () => {
  test.skip(
    credentials === null,
    "No e2e credentials: run the provisioning step that writes .tmp/e2e-creds.env",
  );

  test("a wrong password shows the generic copy and stays on the login page", async ({
    page,
  }) => {
    await page.goto("/pt-BR/entrar");

    await page.getByLabel("E-mail").fill(credentials!.email);
    await page.getByLabel("Senha").fill("definitely-not-the-password");
    await page.getByRole("button", { name: "Entrar" }).click();

    // The exact approved string, and it must not name which field failed.
    await expect(
      page.getByText(
        "E-mail ou senha incorretos. Verifique os dados e tente novamente.",
      ),
    ).toBeVisible();

    await expect(page).toHaveURL(/\/pt-BR\/entrar$/);
  });

  test("valid credentials land on the dashboard with the account rendered", async ({
    page,
  }) => {
    await page.goto("/pt-BR/entrar");

    await page.getByLabel("E-mail").fill(credentials!.email);
    await page.getByLabel("Senha").fill(credentials!.password);
    await page.getByRole("button", { name: "Entrar" }).click();

    await expect(page).toHaveURL(/\/pt-BR\/painel$/, { timeout: 15_000 });
    await expect(page.getByRole("heading", { name: "Sua conta" })).toBeVisible();
    // The e-mail legitimately appears twice (sidebar identity + account row),
    // so the assertion is scoped to the account card's region.
    await expect(
      page.getByRole("main").getByText(credentials!.email),
    ).toBeVisible();
  });
});
