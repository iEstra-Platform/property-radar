import Link from "next/link";
export function Header() {
  return (
    <header className="site-header">
      <Link className="wordmark" href="/">
        PropertyRadar <span>PH</span>
      </Link>
      <nav aria-label="Main navigation">
        <Link href="/properties">Properties</Link>
        <Link href="/condos">Condominiums</Link>
        <Link href="/properties/foreclosed">Foreclosures</Link>
        <Link href="/intelligence/market">Market insights</Link>
        <Link href="/intelligence/calculators">Calculators</Link>
        <details className="site-account-menu">
          <summary>More</summary>
          <div>
            <Link href="/account/saved-properties">Saved properties</Link>
            <Link href="/account/saved-searches">Alerts</Link>
            <Link href="/pricing">Pricing</Link>
            <Link href="/account">Account</Link>
          </div>
        </details>
      </nav>
    </header>
  );
}
export function Footer() {
  return (
    <footer className="site-footer">
      <div>
        <strong>PropertyRadar PH</strong>
        <p>Property and condominium intelligence for the Philippines.</p>
      </div>
      <nav aria-label="Footer navigation">
        <Link href="/properties">PropertyRadar</Link>
        <Link href="/condos">CondoRadar</Link>
        <Link href="/marketplace">Property services</Link>
        <Link href="/pricing">Pricing</Link>
        <Link href="/intelligence/calculators">Calculators</Link>
      </nav>
      <small>
        Starting with Cebu. All prices will be displayed in Philippine pesos.
      </small>
    </footer>
  );
}
