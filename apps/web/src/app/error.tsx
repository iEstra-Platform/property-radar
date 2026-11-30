"use client";
import { ErrorState } from "../components/molecules/states";
export default function Error({ reset }: { reset: () => void }) {
  return <ErrorState retry={reset} />;
}
