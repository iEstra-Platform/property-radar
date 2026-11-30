"use client";

import { useState, type FormEvent } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { Button } from "../../components/atoms";

type Kind = "mortgage" | "equity" | "acquisition" | "rental";
type Field = { key: string; label: string; initial: string; unit?: "php" | "percent"; step?: string };
type Result = { kind: Kind; currency: "PHP"; data: Record<string, number | null>; assumptions: string[] };

const configurations: Record<Kind, { title: string; description: string; fields: Field[] }> = {
  mortgage: {
    title: "Mortgage calculator",
    description: "Estimate the fixed monthly principal-and-interest payment from a loan amount, annual rate and term.",
    fields: [
      { key: "principal_minor", label: "Loan amount", initial: "3000000", unit: "php" },
      { key: "annual_rate_bps", label: "Annual interest rate", initial: "7", unit: "percent", step: "0.01" },
      { key: "term_months", label: "Loan term (months)", initial: "240", step: "1" },
    ],
  },
  equity: {
    title: "Equity payment calculator",
    description: "Estimate the down payment and monthly equity amount after a reservation fee.",
    fields: [
      { key: "price_minor", label: "Contract price", initial: "5000000", unit: "php" },
      { key: "reservation_fee_minor", label: "Reservation fee", initial: "25000", unit: "php" },
      { key: "equity_bps", label: "Equity share", initial: "20", unit: "percent", step: "0.01" },
      { key: "equity_months", label: "Equity term (months)", initial: "24", step: "1" },
    ],
  },
  acquisition: {
    title: "Total acquisition cost",
    description: "Add user-supplied closing, renovation, furnishing, insurance and tax estimates to the asking price.",
    fields: [
      { key: "price_minor", label: "Asking price", initial: "5000000", unit: "php" },
      { key: "closing_costs_minor", label: "Closing costs", initial: "0", unit: "php" },
      { key: "renovation_minor", label: "Renovation", initial: "0", unit: "php" },
      { key: "furnishing_minor", label: "Furnishing", initial: "0", unit: "php" },
      { key: "insurance_minor", label: "Insurance", initial: "0", unit: "php" },
      { key: "taxes_minor", label: "Taxes", initial: "0", unit: "php" },
    ],
  },
  rental: {
    title: "Rental return calculator",
    description: "Estimate rental income after vacancy and recurring operating costs.",
    fields: [
      { key: "price_minor", label: "Property price", initial: "10000000", unit: "php" },
      { key: "monthly_rent_minor", label: "Monthly rent", initial: "50000", unit: "php" },
      { key: "monthly_costs_minor", label: "Monthly operating costs", initial: "8000", unit: "php" },
      { key: "vacancy_bps", label: "Vacancy allowance", initial: "5", unit: "percent", step: "0.1" },
    ],
  },
};

function formatValue(key: string, value: number | null): string {
  if (value === null) return "Unknown";
  if (key.endsWith("_minor"))
    return `PHP ${(value / 100).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  if (key.endsWith("_bps")) return `${(value / 100).toFixed(2)}%`;
  return value.toLocaleString("en-PH");
}

export function InvestmentCalculator() {
  const [kind, setKind] = useState<Kind>("mortgage");
  const [values, setValues] = useState<Record<string, string>>({});
  const [result, setResult] = useState<Result | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const config = configurations[kind];

  function selectKind(next: Kind) {
    setKind(next);
    setValues(Object.fromEntries(configurations[next].fields.map((field) => [field.key, field.initial])));
    setResult(null);
    setError("");
  }

  async function calculate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      const body = Object.fromEntries(config.fields.map((field) => {
        const value = Number(values[field.key] ?? field.initial);
        return [field.key, field.unit === "php" ? Math.round(value * 100) : field.unit === "percent" ? Math.round(value * 100) : Math.trunc(value)];
      }));
      const response = await api<{ data: Result }>(`/intelligence/calculators/${kind}`, {
        method: "POST",
        body: JSON.stringify(body),
      });
      setResult(response.data);
    } catch (reason) {
      setError(errorMessage(reason));
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="property-detail">
      <p className="eyebrow">PROPERTY INTELLIGENCE</p>
      <h1>Investment calculators</h1>
      <nav aria-label="Calculator type" className="filter-actions">
        {(["mortgage", "equity", "acquisition", "rental"] as const).map((option) => (
          <Button key={option} aria-pressed={kind === option} onClick={() => selectKind(option)}>
            {configurations[option].title}
          </Button>
        ))}
      </nav>
      <h2>{config.title}</h2>
      <p>{config.description}</p>
      <form className="form-grid" onSubmit={calculate}>
        {config.fields.map((field) => (
          <label key={field.key}>
            {field.label}{field.unit === "php" ? " (PHP)" : field.unit === "percent" ? " (%)" : ""}
            <input
              inputMode="decimal"
              type="number"
              min="0"
              step={field.step ?? (field.unit === "php" ? "0.01" : "1")}
              required
              value={values[field.key] ?? field.initial}
              onChange={(event) => setValues((current) => ({ ...current, [field.key]: event.target.value }))}
            />
          </label>
        ))}
        <Button disabled={busy}>{busy ? "Calculating…" : "Calculate"}</Button>
      </form>
      {error && <p role="alert">{error}</p>}
      {result && (
        <section aria-live="polite">
          <h3>Estimate</h3>
          <dl className="detail-facts">
            {Object.entries(result.data).map(([key, value]) => (
              <div key={key}><dt>{key.replaceAll("_", " ")}</dt><dd>{formatValue(key, value)}</dd></div>
            ))}
          </dl>
        </section>
      )}
      <p className="muted">
        Amounts are calculated in integer centavos. Interest, vacancy and costs are assumptions entered here;
        actual financing and ownership costs can differ. These estimates do not guarantee returns or appreciation.
      </p>
    </section>
  );
}
