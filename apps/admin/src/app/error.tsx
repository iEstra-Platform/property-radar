"use client";
import { Alert, Button } from "@mui/material";
export default function Error({ reset }: { reset: () => void }) {
  return (
    <Alert severity="error" action={<Button onClick={reset}>Try again</Button>}>
      Unable to load this page.
    </Alert>
  );
}
