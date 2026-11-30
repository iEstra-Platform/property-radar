import type { Metadata } from "next";
import type { ReactNode } from "react";
import logo from "@propertyradar/design-tokens/brand/iestra-logo.png";
import { Header, Footer } from "../components/organisms/site-chrome";
import "../styles/globals.css";
export const metadata: Metadata = {
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:8080"),
  title: {
    default: "iestra | Real estate, in perspective.",
    template: "%s | iestra",
  },
  description:
    "Explore Philippine properties and condominium developments. Coverage starts in Cebu.",
  icons: { icon: logo.src },
  openGraph: { siteName: "iestra", locale: "en_PH", type: "website" },
};
export default function RootLayout({ children }: { children: ReactNode }) {
  return (
    <html lang="en-PH">
      <body>
        <a href="#main" className="skip-link">
          Skip to content
        </a>
        <Header />
        <main id="main">{children}</main>
        <Footer />
      </body>
    </html>
  );
}
