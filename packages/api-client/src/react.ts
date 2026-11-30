"use client";
import { useCallback, useEffect, useState } from "react";
import type { ApiSuccess, IdentityState } from "@propertyradar/shared-types";
import { api, ApiClientError, errorMessage } from "./index";
export function useSession() {
  const [revision, setRevision] = useState(0);
  const [state, setState] = useState<{
    session: IdentityState | null;
    ready: boolean;
    error: string | null;
  }>({ session: null, ready: false, error: null });
  useEffect(() => {
    const controller = new AbortController();
    api<ApiSuccess<IdentityState>>("/auth/state", { signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted)
          setState({ session: data, ready: true, error: null });
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted)
          setState({
            session: null,
            ready: true,
            error:
              error instanceof ApiClientError && error.status === 401
                ? null
                : errorMessage(error),
          });
      });
    return () => controller.abort();
  }, [revision]);
  return {
    ...state,
    reload: useCallback(() => setRevision((value) => value + 1), []),
  };
}

export function useApiData<T>(path: string | null) {
  const [revision, setRevision] = useState(0);
  const [state, setState] = useState<{
    path: string | null;
    value?: T;
    error?: string;
    ready: boolean;
  }>({ path: null, ready: false });
  useEffect(() => {
    if (!path) return;
    const controller = new AbortController();
    api<T>(path, { signal: controller.signal })
      .then((value) => {
        if (!controller.signal.aborted) setState({ path, value, ready: true });
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted)
          setState({ path, error: errorMessage(error), ready: true });
      });
    return () => controller.abort();
  }, [path, revision]);
  return {
    data: state.path === path ? state.value : undefined,
    error: state.path === path ? state.error : undefined,
    ready: !path || (state.path === path && state.ready),
    reload: useCallback(() => setRevision((value) => value + 1), []),
  };
}
export function useMfaFlow() {
  const [setup, setSetup] = useState<{ secret: string; uri: string } | null>(
    null,
  );
  const [codes, setCodes] = useState<string[]>([]);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [pending, setPending] = useState(false);
  async function run<T>(
    path: string,
    body: Record<string, string>,
  ): Promise<T | null> {
    setError("");
    setMessage("");
    setPending(true);
    try {
      const response = await api<ApiSuccess<T>>(`/auth/mfa/${path}`, {
        method: "POST",
        body: JSON.stringify(body),
      });
      return response.data;
    } catch (error) {
      setError(errorMessage(error));
      return null;
    } finally {
      setPending(false);
    }
  }
  return {
    setup,
    codes,
    error,
    message,
    pending,
    enroll: async (password: string) => {
      const data = await run<{ secret: string; uri: string }>("enroll", {
        password,
      });
      if (data) setSetup(data);
      return !!data;
    },
    confirm: async (code: string) => {
      const data = await run<{ recovery_codes: string[] }>("confirm", { code });
      if (data) {
        setCodes(data.recovery_codes);
        setSetup(null);
        setMessage("MFA enabled. Save your recovery codes before continuing.");
      }
      return !!data;
    },
    challenge: async (code: string) => !!(await run("challenge", { code })),
    disable: async (password: string, code: string) => {
      const data = await run("disable", { password, code });
      if (data) {
        setCodes([]);
        setMessage("MFA disabled.");
      }
      return !!data;
    },
    regenerate: async (password: string) => {
      const data = await run<{ recovery_codes: string[] }>("recovery-codes", {
        password,
      });
      if (data) {
        setCodes(data.recovery_codes);
        setMessage("Previous recovery codes have been replaced.");
      }
    },
    hideCodes: () => setCodes([]),
  };
}
