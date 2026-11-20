import { readFileSync } from "node:fs";
import path from "node:path";
import { expect, test, type Page } from "@playwright/test";

/**
 * Tenancy end to end (RF-005, D-22, D-23): the switcher exists only when there
 * is something to switch, switching really changes the tenant, and the tenant
 * URL is shareable.
 *
 * The identities come from `php artisan tenancy:demo-data`, and the password
 * from a gitignored file — never from the repository.
 */
const CREDENTIALS_FILE = path.resolve(process.cwd(), "../.tmp/e2e-tenancy.env");

function loadCredentials(): {
  one: string;
  two: string;
  password: string;
} | null {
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
    const one = map.get("ONE_EMAIL");
    const two = map.get("TWO_EMAIL");
    const password = map.get("TENANCY_PASSWORD");

    return one && two && password ? { one, two, password } : null;
  } catch {
    return null;
  }
}

const credentials = loadCredentials();

async function signIn(page: Page, email: string, password: string): Promise<void> {
  await page.goto("/pt-BR/entrar");
  await page.getByLabel("E-mail").fill(email);
  await page.getByLabel("Senha").fill(password);
  await page.getByRole("button", { name: "Entrar" }).click();
  await expect(page).toHaveURL(/\/pt-BR\/c\/[a-z-]+\/painel$/, { timeout: 20_000 });
}

test.describe("tenant context", () => {
  test.skip(
    credentials === null,
    "No tenancy credentials: run `php artisan tenancy:demo-data --password=…` and write .tmp/e2e-tenancy.env",
  );

  test("a user with one consultancy sees no switcher at all", async ({ page }) => {
    await signIn(page, credentials!.one, credentials!.password);

    // The canonical URL carries the tenant slug (D-22).
    await expect(page).toHaveURL(/\/pt-BR\/c\/consultoria-alfa\/painel$/);

    // Absent from the DOM, not disabled (D-23).
    await expect(
      page.getByRole("button", { name: "Trocar de consultoria" }),
    ).toHaveCount(0);

    await expect(page.getByRole("heading", { name: "Sua conta" })).toBeVisible();
  });

  test("a user with two consultancies can switch and the URL follows", async ({ page }) => {
    await signIn(page, credentials!.two, credentials!.password);

    const trigger = page.getByRole("button", { name: "Trocar de consultoria" });
    await expect(trigger).toBeVisible();

    await trigger.click();
    await expect(page.getByPlaceholder("Buscar consultoria")).toBeVisible();

    // Two options, the active one marked.
    await expect(page.getByTestId("tenant-option-consultoria-alfa")).toBeVisible();
    await expect(page.getByTestId("tenant-option-zulu-consultoria")).toBeVisible();

    await page.getByTestId("tenant-option-zulu-consultoria").click();

    // The backend rotated the session and the URL now names Zulu.
    await expect(page).toHaveURL(/\/pt-BR\/c\/zulu-consultoria\/painel$/, {
      timeout: 20_000,
    });

    // The sidebar label comes from the tenant, not from the previous tenant.
    await expect(
      page.getByRole("complementary").getByText("Zulu Consultoria"),
    ).toBeVisible();
  });

  test("a tenant URL is shareable and resolves directly", async ({ page }) => {
    await signIn(page, credentials!.two, credentials!.password);

    // Switch so the session claims Zulu, then open its URL cold.
    await page.getByRole("button", { name: "Trocar de consultoria" }).click();
    await page.getByTestId("tenant-option-zulu-consultoria").click();
    await expect(page).toHaveURL(/\/pt-BR\/c\/zulu-consultoria\/painel$/);

    await page.goto("/pt-BR/c/zulu-consultoria/painel");
    await expect(page.getByRole("heading", { name: "Sua conta" })).toBeVisible();
    await expect(page.getByRole("complementary").getByText("Zulu Consultoria")).toBeVisible();
  });

  test("an unknown tenant slug is a 404, never a peek", async ({ page }) => {
    await signIn(page, credentials!.one, credentials!.password);

    const response = await page.goto("/pt-BR/c/consultoria-inexistente/painel");
    expect(response?.status()).toBe(404);
  });
});
