import Link from "next/link";
export function Header() {
  return (
    <header className="site-header">
      <Link className="wordmark" href="/">
        PropertyRadar <span>PH</span>
      </Link>
      <nav aria-label="Main navigation">
        <Link href="/property-radar">Browse properties</Link>
        <Link href="/condo-radar">New developments</Link>
        <Link href="/account">Account</Link>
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
        <Link href="/property-radar">PropertyRadar</Link>
        <Link href="/condo-radar">CondoRadar</Link>
      </nav>
      <small>
        Starting with Cebu. All prices will be displayed in Philippine pesos.
      </small>
    </footer>
  );
}
