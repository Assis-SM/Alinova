import { describe, expect, it } from "vitest";
import { formatDate, formatDateTime, formatMoney } from "./format";

describe("pt-BR formatting", () => {
  it("renders dates as dd/mm/aaaa", () => {
    expect(formatDate("2026-11-11T12:00:00Z")).toBe("11/11/2026");
    // 02:00Z is still 11/11 in São Paulo (UTC-3), and 01/01 locally.
    expect(formatDate("2026-01-01T02:00:00Z")).toBe("31/12/2025");
  });

  it("renders date and time in America/Sao_Paulo, not the host zone", () => {
    expect(formatDateTime("2026-11-11T12:00:00Z")).toBe("11/11/2026 09:00");
  });

  it("renders money from minor units with a decimal comma", () => {
    expect(formatMoney(123456)).toBe("R$ 1.234,56");
    expect(formatMoney(50)).toBe("R$ 0,50");
    expect(formatMoney(0)).toBe("R$ 0,00");
  });
});
