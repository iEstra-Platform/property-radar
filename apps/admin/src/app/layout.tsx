import type { ReactNode } from "react";
import { Providers } from "../components/providers";
import { AccessBoundary } from "../components/access-boundary";
export const metadata = {
  title: "Administration | PropertyRadar PH",
  robots: { index: false, follow: false },
};
export default function Layout({ children }: { children: ReactNode }) {
  return (
    <html lang="en-PH">
      <body>
        <Providers>
          <AccessBoundary>{children}</AccessBoundary>
        </Providers>
      </body>
    </html>
  );
}
