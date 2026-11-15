import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

/**
 * Guards the two rules the UI contract states as defects when broken:
 *
 *  1. "Every semantic token declares both values; a token with a single value
 *     is a defect." — a colour that exists only in the dark block means the
 *     light theme is partial, and nobody notices until a user does.
 *  2. "Exactly four sizes and exactly two weights across the whole product;
 *     no size below 14px" — a 12px caption or a 500 weight is a contract bug,
 *     not a styling choice.
 */
const cssPath = fileURLToPath(new URL("./tokens.css", import.meta.url));
const css = readFileSync(cssPath, "utf8");

type Rule = { selector: string; body: string };

function parseRules(source: string): Rule[] {
  const withoutComments = source.replace(/\/\*[\s\S]*?\*\//g, "");
  return [...withoutComments.matchAll(/([^{}]+)\{([^{}]*)\}/g)]
    .map((match) => ({
      selector: (match[1] ?? "").trim(),
      body: match[2] ?? "",
    }))
    .filter((rule) => rule.selector.length > 0);
}

function declarations(body: string): Map<string, string> {
  const entries = [...body.matchAll(/(--[a-zA-Z0-9-]+)\s*:\s*([^;]+);/g)].map(
    (match) => [match[1] ?? "", (match[2] ?? "").trim()] as const,
  );
  return new Map(entries);
}

const rules = parseRules(css);

const darkRule = rules.find(
  (rule) => rule.selector.includes(":root") && rule.selector.includes("dark"),
);
const lightRule = rules.find((rule) => rule.selector.includes('[data-theme="light"]'));
const themeRule = rules.find((rule) => rule.selector.startsWith("@theme"));

const darkTokens = declarations(darkRule?.body ?? "");
const lightTokens = declarations(lightRule?.body ?? "");
const scaleTokens = declarations(themeRule?.body ?? "");

describe("design tokens", () => {
  it("declares the palette the UI contract measured, not a lookalike", () => {
    expect(darkTokens.get("--color-canvas")).toBe("#192438");
    expect(darkTokens.get("--color-surface")).toBe("#30384d");
    expect(darkTokens.get("--color-accent")).toBe("#d2af37");
    expect(darkTokens.get("--color-on-accent")).toBe("#192438");
    expect(darkTokens.get("--color-text")).toBe("#ffffff");
    expect(darkTokens.get("--color-text-muted")).toBe("#a9b1be");
  });

  it("declares a light block, so the theme cannot be dark-only", () => {
    expect(lightRule).toBeDefined();
    expect(lightTokens.size).toBeGreaterThanOrEqual(darkTokens.size);
  });

  it("every semantic token in the dark block is mirrored in the light block", () => {
    const missing = [...darkTokens.keys()].filter((name) => !lightTokens.has(name));
    expect(missing).toEqual([]);
  });

  it("the light block declares no token the dark block lacks", () => {
    const orphaned = [...lightTokens.keys()].filter((name) => !darkTokens.has(name));
    expect(orphaned).toEqual([]);
  });

  it("keeps exactly two weights and no type size below 14px", () => {
    const weights = [...scaleTokens.entries()]
      .filter(([name]) => name.startsWith("--font-weight-"))
      .map(([, value]) => value)
      .sort();
    expect(weights).toEqual(["400", "600"]);

    const sizes = [...scaleTokens.entries()]
      .filter(([name]) => name.startsWith("--text-"))
      .map(([name, value]) => ({ name, px: Number.parseFloat(value) }));
    expect(sizes.length).toBeGreaterThan(0);
    for (const size of sizes) {
      expect(size.px, `${size.name} must not be below 14px`).toBeGreaterThanOrEqual(14);
    }
  });
});
