import type { ReactNode } from "react";
import { Button } from "../atoms";
export function EmptyState({
  title,
  children,
}: {
  title: string;
  children: ReactNode;
}) {
  return (
    <section className="state">
      <h2>{title}</h2>
      <p>{children}</p>
    </section>
  );
}
export function ErrorState({ retry }: { retry: () => void }) {
  return (
    <section role="alert" className="state">
      <h2>Unable to load this page</h2>
      <p>Please try again.</p>
      <Button onClick={retry}>Try again</Button>
    </section>
  );
}
