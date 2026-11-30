import { Suspense } from "react";
import { AuthForm } from "../../features/authentication/auth-form";
import { Skeleton } from "../../components/atoms";
export default function Page() {
  return (
    <Suspense fallback={<Skeleton />}>
      <AuthForm mode="reset-password" />
    </Suspense>
  );
}
