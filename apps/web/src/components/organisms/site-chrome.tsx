"use client";
import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useSession } from "@propertyradar/api-client/react";
import logo from "@propertyradar/design-tokens/brand/iestra-logo.png";
import { useState } from "react";

const links = [["/properties", "Properties"], ["/condos", "Condominiums"], ["/properties/foreclosed", "Foreclosures"], ["/intelligence/market", "Market insights"], ["/intelligence/calculators", "Calculators"]] as const;
export function Header() {
  const [open, setOpen] = useState(false);
  const path = usePathname();
  const { session, ready } = useSession();
  return <header className="site-header" onKeyDown={(event) => { if (event.key === "Escape") { setOpen(false); const target = event.target as HTMLElement; const details = target.closest("details"); if (details) { details.open = false; details.querySelector("summary")?.focus(); } else document.getElementById("mobile-nav-button")?.focus(); } }}>
    <Link className="brand-logo" href="/" aria-label="iestra home"><Image src={logo} alt="iestra" width={174} height={58} priority /></Link>
    <button id="mobile-nav-button" className="mobile-nav-button" type="button" aria-expanded={open} aria-controls="primary-navigation" onClick={() => setOpen(!open)}>{open ? "Close" : "Menu"}</button>
    <nav id="primary-navigation" className={`site-nav ${open ? "is-open" : ""}`} aria-label="Main navigation">
      {links.map(([href, label]) => <Link key={href} href={href} aria-current={path === href ? "page" : undefined} onClick={() => setOpen(false)}>{label}</Link>)}
      <details className="site-account-menu"><summary>Account</summary><div>
        <Link href="/account/saved-properties" onClick={() => setOpen(false)}>Saved properties</Link>
        <Link href="/account/saved-developments" onClick={() => setOpen(false)}>Saved developments</Link>
        <Link href="/account/saved-searches" onClick={() => setOpen(false)}>Saved searches</Link>
        <Link href="/pricing" onClick={() => setOpen(false)}>Pricing</Link>
        {ready && !session?.authenticated && <><Link href="/login" onClick={() => setOpen(false)}>Sign in</Link><Link href="/register" onClick={() => setOpen(false)}>Register</Link></>}
        {session?.authenticated && <Link href="/account" onClick={() => setOpen(false)}>Manage account</Link>}
      </div></details>
    </nav>
  </header>;
}
export function Footer() {
  return <footer className="site-footer"><div><strong>iestra</strong><p>Real estate, in perspective.</p></div><nav aria-label="Footer navigation"><Link href="/properties">Properties</Link><Link href="/condos">Condominiums</Link><Link href="/marketplace">Property services</Link><Link href="/pricing">Pricing</Link><Link href="/intelligence/calculators">Calculators</Link></nav><small>Starting with Cebu. Prices are shown in Philippine pesos.</small></footer>;
}
