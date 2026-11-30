"use client";
import { useCallback, useRef, useState } from "react";
import Link from "next/link";
import {
  Alert,
  Box,
  Button,
  Dialog,
  DialogTitle,
  DialogContent,
  DialogActions,
  Stack,
  TextField,
  Typography,
  Checkbox,
  FormControlLabel,
  Tabs,
  Tab,
} from "@mui/material";
import {
  getGridStringOperators,
  getGridSingleSelectOperators,
  type GridColDef,
  type GridRenderCellParams,
} from "@mui/x-data-grid";
import type { Dayjs } from "dayjs";
import { api, errorMessage } from "@propertyradar/api-client";
import { useSession, useApiData } from "@propertyradar/api-client/react";
import type { ApiSuccess } from "@propertyradar/shared-types";
import {
  ServerGrid,
  type GridRequest,
  type GridPage,
} from "../../components/server-grid";
import { DateRangeFilter } from "../../components/date-range-filter";
type Resource =
  | "users"
  | "administrators"
  | "organizations"
  | "roles"
  | "account-activity"
  | "verification-requests"
  | "audit-logs";
type Row = { id: string; [key: string]: unknown };
interface Result {
  data: Row[];
  pagination: {
    total?: number | null;
    has_more?: boolean;
    next_cursor?: string | null;
  };
}
const configuration: Record<
  Resource,
  { title: string; fields: [string, string, number][]; sorts: string[] }
> = {
  users: {
    title: "Users",
    fields: [
      ["name", "Name", 180],
      ["email", "Email address", 230],
      ["status", "Status", 110],
      ["email_verified_at", "Email verified", 160],
      ["role_names", "Roles", 220],
      ["organization_count", "Organizations", 130],
      ["created_at", "Registered", 180],
    ],
    sorts: ["name", "email", "status", "created_at"],
  },
  administrators: {
    title: "Administrators",
    fields: [
      ["name", "Name", 180],
      ["email", "Email address", 230],
      ["status", "Status", 110],
      ["role_names", "Roles", 220],
      ["email_verified_at", "Email verified", 160],
    ],
    sorts: ["name", "email", "status", "created_at"],
  },
  organizations: {
    title: "Organizations",
    fields: [
      ["name", "Organization", 240],
      ["type", "Type", 150],
      ["owner_name", "Owner", 180],
      ["status", "Status", 110],
      ["verification_status", "Verification", 130],
      ["created_at", "Created", 180],
    ],
    sorts: ["name", "status", "verification_status", "created_at"],
  },
  roles: {
    title: "Roles and permissions",
    fields: [
      ["name", "Role", 240],
      ["key", "Key", 230],
      ["assignment_rank", "Assignment rank", 150],
      ["privileged", "Privileged", 120],
    ],
    sorts: ["name", "assignment_rank"],
  },
  "account-activity": {
    title: "Account activity",
    fields: [
      ["occurred_at", "Timestamp", 190],
      ["actor", "Actor", 180],
      ["action", "Action", 300],
      ["target_id", "Target", 260],
    ],
    sorts: [],
  },
  "verification-requests": {
    title: "Verification requests",
    fields: [
      ["organization_name", "Organization", 230],
      ["status", "Status", 120],
      ["statement", "Business information", 300],
      ["review_reason", "Review reason", 250],
      ["created_at", "Requested", 180],
    ],
    sorts: ["status", "created_at"],
  },
  "audit-logs": {
    title: "Audit logs",
    fields: [
      ["occurred_at", "Timestamp", 190],
      ["actor", "Actor", 180],
      ["action", "Action", 300],
      ["target_type", "Resource", 140],
      ["target_id", "Target", 260],
      ["reason", "Reason", 260],
      ["request_id", "Request ID", 280],
    ],
    sorts: [],
  },
};
function display(value: unknown, field: string): string {
  if (value == null) return "—";
  if (field.endsWith("_at"))
    return new Intl.DateTimeFormat("en-PH", {
      timeZone: "Asia/Manila",
      dateStyle: "medium",
      timeStyle: "short",
    }).format(new Date(String(value)));
  return typeof value === "boolean" ? (value ? "Yes" : "No") : String(value);
}
export function AdministrationResource({ resource }: { resource: Resource }) {
  const settings = configuration[resource];
  const state = useSession();
  const [q, setQ] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [verified, setVerified] = useState("");
  const [organization, setOrganization] = useState("");
  const [dates, setDates] = useState<{
    start: Dayjs | null;
    end: Dayjs | null;
  }>({ start: null, end: null });
  const [selected, setSelected] = useState<Row | null>(null);
  const [revision, setRevision] = useState(0);
  const chronological =
    resource === "audit-logs" || resource === "account-activity";
  const cursors = useRef<Record<number, string>>({});
  const queryKey = useRef("");
  const load = useCallback(
    async (
      request: GridRequest,
      signal: AbortSignal,
    ): Promise<GridPage<Row>> => {
      const params = new URLSearchParams({
        per_page: String(request.perPage),
        page: String(request.page),
      });
      if (search) params.set("q", search);
      if (status) params.set("status", status);
      if (verified) params.set("verified", verified);
      if (organization) params.set("organization_id", organization);
      if (dates.start?.isValid())
        params.set("from", dates.start.format("YYYY-MM-DD"));
      if (dates.end?.isValid())
        params.set("to", dates.end.format("YYYY-MM-DD"));
      const sort = request.sort[0];
      if (sort?.sort) {
        params.set("sort", sort.field);
        params.set("direction", sort.sort);
      }
      const filter = request.filter.items[0];
      if (
        filter &&
        filter.value != null &&
        ["name", "email", "action", "organization_name"].includes(filter.field)
      ) {
        params.set("q", String(filter.value).slice(0, 120));
        params.set("filter_field", filter.field);
      } else if (filter?.field === "status" && filter.value)
        params.set("status", String(filter.value));
      if (chronological) {
        const key = JSON.stringify({
          search,
          status,
          dates,
          perPage: request.perPage,
          filter: request.filter,
        });
        if (queryKey.current !== key) {
          cursors.current = {};
          queryKey.current = key;
        }
        const cursor = cursors.current[request.page];
        if (cursor) params.set("cursor", cursor);
      }
      const response = await api<Result>(`/admin/${resource}?${params}`, {
        signal,
      });
      if (response.pagination.next_cursor)
        cursors.current[request.page + 1] = response.pagination.next_cursor;
      return {
        rows: response.data,
        total: response.pagination.total ?? -1,
        hasNextPage: chronological
          ? !!response.pagination.next_cursor
          : response.pagination.has_more,
      };
    },
    [resource, search, status, verified, organization, dates, chronological],
  );
  const columns: GridColDef<Row>[] = settings.fields.map(
    ([field, headerName, width]) => ({
      field,
      headerName,
      width,
      sortable: settings.sorts.includes(field),
      filterable: [
        "name",
        "email",
        "status",
        "action",
        "organization_name",
      ].includes(field),
      ...(field === "status"
        ? {
            type: "singleSelect" as const,
            valueOptions: [
              "active",
              "suspended",
              "deactivated",
              "pending",
              "approved",
              "rejected",
            ],
            filterOperators: getGridSingleSelectOperators().filter(
              (operator) => operator.value === "is",
            ),
          }
        : {
            filterOperators: getGridStringOperators().filter(
              (operator) => operator.value === "contains",
            ),
          }),
      valueFormatter: (value: unknown) => display(value, field),
    }),
  );
  columns.push({
    field: "actions",
    headerName: "Details",
    width: 110,
    sortable: false,
    filterable: false,
    renderCell: (params: GridRenderCellParams<Row>) => (
      <Button onClick={() => setSelected(params.row)}>View</Button>
    ),
  });
  return (
    <Box>
      <Typography component="h1" variant="h1" gutterBottom>
        {settings.title}
      </Typography>
      <Stack
        component="form"
        direction={{ xs: "column", md: "row" }}
        spacing={2}
        sx={{ my: 3 }}
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(q);
          setRevision((value) => value + 1);
        }}
      >
        <TextField
          label="Search"
          size="small"
          value={q}
          onChange={(event) => setQ(event.target.value)}
          slotProps={{ htmlInput: { maxLength: 120 } }}
        />
        {[
          "users",
          "administrators",
          "organizations",
          "verification-requests",
        ].includes(resource) && (
          <TextField
            label="Status"
            select
            size="small"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value);
              setRevision((value) => value + 1);
            }}
            slotProps={{ select: { native: true } }}
          >
            <option value="">All</option>
            {(resource === "verification-requests"
              ? ["pending", "approved", "rejected"]
              : resource === "organizations"
                ? ["active", "suspended"]
                : ["active", "suspended", "deactivated"]
            ).map((value) => (
              <option key={value} value={value}>
                {value}
              </option>
            ))}
          </TextField>
        )}
        {(resource === "users" || resource === "administrators") && (
          <>
            <TextField
              label="Email verification"
              select
              size="small"
              value={verified}
              onChange={(event) => {
                setVerified(event.target.value);
                setRevision((value) => value + 1);
              }}
              slotProps={{ select: { native: true } }}
            >
              <option value="">All</option>
              <option value="yes">Verified</option>
              <option value="no">Unverified</option>
            </TextField>
            <TextField
              label="Organization public ID"
              size="small"
              value={organization}
              onChange={(event) => setOrganization(event.target.value)}
            />
          </>
        )}
        {chronological && (
          <DateRangeFilter
            value={dates}
            onChange={(value) => {
              setDates(value);
              setRevision((current) => current + 1);
            }}
          />
        )}
        <Button type="submit" variant="outlined">
          Apply filters
        </Button>
      </Stack>
      {chronological && (
        <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
          Dates use Asia/Manila. Select up to 31 days; the default covers the
          last 14 days.
        </Typography>
      )}
      <ServerGrid
        key={`${resource}:${revision}`}
        resource={`${resource}:${revision}`}
        columns={columns}
        allowedFields={settings.fields.map(([field]) => field)}
        load={load}
      />
      {selected && (
        <ResourceDetails
          resource={resource}
          row={selected}
          permissions={state.session?.user?.permissions ?? []}
          onClose={() => setSelected(null)}
          onChanged={() => {
            setSelected(null);
            setRevision((value) => value + 1);
          }}
        />
      )}
    </Box>
  );
}
interface UserDetails {
  can_manage: boolean;
  id: string;
  name: string;
  email: string;
  status: string;
  mfa_enabled: boolean;
  email_verified_at: string | null;
  roles: { id: string; name: string }[];
  organizations: { id: string; name: string; role: string }[];
  organizations_has_more: boolean;
  deletion_requests: { id: string; reason: string; created_at: string }[];
}
interface RoleDetails {
  can_manage: boolean;
  id: string;
  name: string;
  privileged: boolean;
  is_owner: boolean;
  permissions: string[];
  available_permissions: string[];
}

function ResourceDetails({
  resource,
  row,
  permissions,
  onClose,
  onChanged,
}: {
  resource: Resource;
  row: Row;
  permissions: string[];
  onClose: () => void;
  onChanged: () => void;
}) {
  const userResource = resource === "users" || resource === "administrators";
  const [membershipPage, setMembershipPage] = useState(1);
  const user = useApiData<ApiSuccess<UserDetails>>(
    userResource ? `/admin/users/${row.id}?page=${membershipPage}` : null,
  );
  const role = useApiData<ApiSuccess<RoleDetails>>(
    resource === "roles" ? `/admin/roles/${row.id}` : null,
  );
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const [selectedRoles, setSelectedRoles] = useState<string[] | null>(null);
  const [selectedPermissions, setSelectedPermissions] = useState<
    string[] | null
  >(null);
  const roles = useApiData<Result>(
    userResource && permissions.includes("users.roles")
      ? "/admin/roles?per_page=100"
      : null,
  );
  const roleValues =
    selectedRoles ?? user.data?.data.roles.map((value) => value.id) ?? [];
  const permissionValues =
    selectedPermissions ?? role.data?.data.permissions ?? [];
  const actionable =
    (userResource && user.data?.data.can_manage) ||
    (resource === "roles" && role.data?.data.can_manage) ||
    (resource === "organizations" &&
      permissions.includes("organizations.manage")) ||
    (resource === "verification-requests" &&
      row.status === "pending" &&
      permissions.includes("verification.review"));
  async function mutate(
    path: string,
    body: Record<string, unknown>,
    method = "POST",
  ) {
    setError("");
    if (reason.trim().length < 5) {
      setError("Enter a reason of at least 5 characters.");
      return;
    }
    setPending(true);
    try {
      await api(path, { method, body: JSON.stringify({ ...body, reason }) });
      onChanged();
    } catch (error) {
      setError(errorMessage(error));
    } finally {
      setPending(false);
    }
  }
  return (
    <Dialog open onClose={onClose} maxWidth="md" fullWidth>
      <DialogTitle>
        {String(
          row.name ?? row.organization_name ?? row.action ?? "Record details",
        )}
      </DialogTitle>
      <DialogContent dividers>
        <Stack spacing={2}>
          {(user.error || role.error || error) && (
            <Alert severity="error">{error || user.error || role.error}</Alert>
          )}
          {error && (
            <Button component={Link} href="/security">
              Confirm identity again
            </Button>
          )}
          {userResource && user.data && (
            <>
              <Typography>
                {user.data.data.email} · {user.data.data.status}
              </Typography>
              <Typography>
                Email verified:{" "}
                {user.data.data.email_verified_at ? "Yes" : "No"} · MFA enabled:{" "}
                {user.data.data.mfa_enabled ? "Yes" : "No"}
              </Typography>
              <Typography>
                Roles:{" "}
                {user.data.data.roles.map((item) => item.name).join(", ") ||
                  "None"}
              </Typography>
              <Typography variant="h6">Organization memberships</Typography>
              {user.data.data.organizations.map((org) => (
                <Typography key={org.id}>
                  {org.name} · {org.role}
                </Typography>
              ))}
              <Stack direction="row">
                {membershipPage > 1 && (
                  <Button onClick={() => setMembershipPage(membershipPage - 1)}>
                    Previous memberships
                  </Button>
                )}
                {user.data.data.organizations_has_more && (
                  <Button onClick={() => setMembershipPage(membershipPage + 1)}>
                    Next memberships
                  </Button>
                )}
              </Stack>
              {user.data.data.deletion_requests.map((request) => (
                <Alert key={request.id} severity="warning">
                  Deletion request: {request.reason}
                </Alert>
              ))}
              {permissions.includes("billing.read") && <UserBillingHistory userId={user.data.data.id} />}
            </>
          )}
          {!userResource && resource !== "roles" && (
            <Box component="dl">
              {Object.entries(row).map(([key, value]) => (
                <Box key={key} sx={{ mb: 1 }}>
                  <Typography component="dt" sx={{ fontWeight: 600 }}>
                    {key.replaceAll("_", " ")}
                  </Typography>
                  <Typography
                    component="dd"
                    sx={{
                      m: 0,
                      overflowWrap: "anywhere",
                      whiteSpace: "pre-wrap",
                    }}
                  >
                    {display(value, key)}
                  </Typography>
                </Box>
              ))}
            </Box>
          )}
          {resource === "roles" && role.data && (
            <>
              <Typography>
                Current permissions:{" "}
                {role.data.data.permissions.join(", ") || "None"}
              </Typography>
              {role.data.data.can_manage &&
                role.data.data.available_permissions.map((key) => (
                  <FormControlLabel
                    key={key}
                    label={key}
                    control={
                      <Checkbox
                        checked={permissionValues.includes(key)}
                        onChange={(event) =>
                          setSelectedPermissions(
                            event.target.checked
                              ? [...permissionValues, key]
                              : permissionValues.filter(
                                  (value) => value !== key,
                                ),
                          )
                        }
                      />
                    }
                  />
                ))}
              {role.data.data.is_owner && (
                <Alert severity="info">
                  The platform owner role is protected.
                </Alert>
              )}
            </>
          )}
          {userResource && user.data?.data.can_manage && roles.data && (
            <>
              <Typography variant="h6">Role assignments</Typography>
              <Typography variant="body2">
                Select the complete set of roles to assign. Current sessions
                will be revoked.
              </Typography>
              {roles.data.data
                .filter(
                  (item) => item.assignable || roleValues.includes(item.id),
                )
                .map((item) => (
                  <FormControlLabel
                    key={item.id}
                    label={String(item.name)}
                    control={
                      <Checkbox
                        disabled={!item.assignable}
                        checked={roleValues.includes(item.id)}
                        onChange={(event) =>
                          setSelectedRoles(
                            event.target.checked
                              ? [...roleValues, item.id]
                              : roleValues.filter((id) => id !== item.id),
                          )
                        }
                      />
                    }
                  />
                ))}
            </>
          )}
          {actionable && (
            <TextField
              label="Administrative reason"
              multiline
              minRows={2}
              required
              value={reason}
              onChange={(event) => setReason(event.target.value)}
              slotProps={{ htmlInput: { maxLength: 500 } }}
            />
          )}
          <Stack direction="row" spacing={1} sx={{ flexWrap: "wrap" }}>
            {userResource &&
              user.data?.data.can_manage &&
              permissions.includes("users.status") && (
                <>
                  <Button
                    disabled={pending}
                    onClick={() => mutate(`/admin/users/${row.id}/suspend`, {})}
                  >
                    Suspend
                  </Button>
                  <Button
                    disabled={pending}
                    onClick={() =>
                      mutate(`/admin/users/${row.id}/reactivate`, {})
                    }
                  >
                    Reactivate
                  </Button>
                </>
              )}
            {userResource &&
              user.data?.data.can_manage &&
              permissions.includes("users.sessions") && (
                <Button
                  disabled={pending}
                  onClick={() =>
                    mutate(`/admin/users/${row.id}/revoke-sessions`, {})
                  }
                >
                  Revoke sessions
                </Button>
              )}
            {userResource &&
              user.data?.data.can_manage &&
              permissions.includes("users.roles") && (
                <Button
                  disabled={pending || roleValues.length === 0}
                  onClick={() =>
                    mutate(`/admin/users/${row.id}/roles`, {
                      role_ids: roleValues,
                    })
                  }
                >
                  Assign selected roles
                </Button>
              )}
            {resource === "roles" && role.data?.data.can_manage && (
              <Button
                disabled={pending}
                onClick={() =>
                  mutate(
                    `/admin/roles/${row.id}`,
                    {
                      name: role.data!.data.name,
                      permissions: permissionValues,
                    },
                    "PUT",
                  )
                }
              >
                Save permissions
              </Button>
            )}
            {resource === "organizations" &&
              permissions.includes("organizations.manage") && (
                <>
                  <Button
                    disabled={pending}
                    onClick={() =>
                      mutate(
                        `/admin/organizations/${row.id}`,
                        { status: "suspended" },
                        "PATCH",
                      )
                    }
                  >
                    Suspend organization
                  </Button>
                  <Button
                    disabled={pending}
                    onClick={() =>
                      mutate(
                        `/admin/organizations/${row.id}`,
                        { status: "active" },
                        "PATCH",
                      )
                    }
                  >
                    Reactivate organization
                  </Button>
                </>
              )}
            {resource === "verification-requests" &&
              row.status === "pending" &&
              permissions.includes("verification.review") && (
                <>
                  <Button
                    disabled={pending}
                    onClick={() =>
                      mutate(`/admin/verification-requests/${row.id}/review`, {
                        status: "approved",
                      })
                    }
                  >
                    Approve verification
                  </Button>
                  <Button
                    disabled={pending}
                    onClick={() =>
                      mutate(`/admin/verification-requests/${row.id}/review`, {
                        status: "rejected",
                      })
                    }
                  >
                    Reject verification
                  </Button>
                </>
              )}
          </Stack>
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose}>Close</Button>
      </DialogActions>
    </Dialog>
  );
}

type BillingHistorySection = "subscriptions" | "payments" | "invoices" | "usage";
type BillingHistoryRow = { id?: string; [key: string]: unknown };
function UserBillingHistory({ userId }: { userId: string }) {
  const [section, setSection] = useState<BillingHistorySection>("subscriptions");
  const titles: { key: BillingHistorySection; title: string; fields: [string, string, number][] }[] = [
    { key: "subscriptions", title: "Subscriptions", fields: [["plan", "Plan", 180], ["interval", "Interval", 100], ["amount_minor", "Price (centavos)", 140], ["status", "Status", 130], ["period_end", "Period ends", 180]] },
    { key: "payments", title: "Payments", fields: [["reference", "Reference", 190], ["provider", "Gateway", 120], ["transaction_type", "Type", 100], ["gross_minor", "Gross (centavos)", 140], ["status", "Status", 120], ["paid_at", "Paid", 180]] },
    { key: "invoices", title: "Invoices", fields: [["invoice_number", "Invoice", 170], ["status", "Status", 120], ["total_minor", "Total (centavos)", 140], ["due_at", "Due", 160], ["paid_at", "Paid", 160]] },
    { key: "usage", title: "Entitlement usage", fields: [["feature", "Feature", 220], ["type", "Type", 120], ["period_key", "Period", 140], ["used", "Used", 100], ["updated_at", "Updated", 180]] },
  ];
  const selected = titles.find(item => item.key === section)!;
  const load = async (request: GridRequest, signal: AbortSignal): Promise<GridPage<BillingHistoryRow>> => {
    const result = await api<{ data: BillingHistoryRow[]; pagination: { has_more: boolean } }>(`/admin/users/${userId}/history/${section}?page=${request.page}&per_page=${request.perPage}`, { signal });
    return { rows: result.data.map((row, index) => ({ ...row, id: row.id ?? `${section}-${index}` })), total: -1, hasNextPage: result.pagination.has_more };
  };
  const columns: GridColDef<BillingHistoryRow>[] = selected.fields.map(([field, headerName, width]) => ({ field, headerName, width, sortable: false, filterable: false, valueFormatter: (value: unknown) => value == null ? "—" : typeof value === "object" ? JSON.stringify(value) : String(value) }));
  return <Box><Typography variant="h6" sx={{ mt: 2 }}>Billing history</Typography><Tabs value={section} onChange={(_, value: BillingHistorySection) => setSection(value)} aria-label="User billing history">{titles.map(item => <Tab key={item.key} value={item.key} label={item.title} />)}</Tabs><ServerGrid key={`user-${section}`} resource={`user-${userId}-${section}`} columns={columns} allowedFields={[]} load={load} /></Box>;
}
