import { Suspense } from "react";
import { VerifyEmail } from "../../features/authentication/verify-email";
export default function Page() {
  return (
    <Suspense fallback={<p>Loading verification…</p>}>
      <VerifyEmail />
    </Suspense>
  );
}
