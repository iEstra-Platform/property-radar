export interface ApiSuccess<T> {
  data: T;
  meta: { request_id: string };
}
export interface ApiError {
  error: { code: string; message: string; details: Record<string, string[]> };
  meta: { request_id: string };
}
export interface CursorPage<T> extends ApiSuccess<T[]> {
  pagination: {
    next_cursor: string | null;
    previous_cursor: string | null;
    per_page: number;
  };
}
export interface OffsetPage<T> extends ApiSuccess<T[]> {
  pagination: { page: number; per_page: number; total: number };
}
export interface Health {
  status: "ok" | "unavailable";
}

export interface IdentityUser {
  id: string;
  name: string;
  email: string;
  status: string;
  mfa_enabled: boolean;
  roles: { id: string; name: string; privileged: boolean }[];
  permissions: string[];
}
export interface IdentityState {
  authenticated: boolean;
  mfa_required?: boolean;
  mfa_enrollment_required?: boolean;
  email_verified?: boolean;
  user?: IdentityUser | null;
}
export interface Message {
  message: string;
  signed_out?: boolean;
}
