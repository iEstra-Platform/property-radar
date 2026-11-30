import { Suspense } from "react";
import { AcceptInvitation } from "../../../../features/account/organizations";
export default function Page() {
  return (
    <Suspense fallback={<p>Loading invitation…</p>}>
      <AcceptInvitation />
    </Suspense>
  );
}
