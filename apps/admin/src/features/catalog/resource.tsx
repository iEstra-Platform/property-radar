"use client";
import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import {
  Alert,
  Box,
  Button,
  Dialog,
  DialogContent,
  DialogTitle,
  FormControlLabel,
  Checkbox,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import type { GridColDef } from "@mui/x-data-grid";
import { getGridStringOperators } from "@mui/x-data-grid";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData, useSession } from "@propertyradar/api-client/react";
import type { ApiSuccess } from "@propertyradar/shared-types";
import { moneyLabel } from "@propertyradar/validation";
import {
  ServerGrid,
  type GridPage,
  type GridRequest,
} from "../../components/server-grid";
import { CatalogEditor } from "./editor";
type Row = { id: string; [key: string]: unknown };
interface Config {
  title: string;
  fields: [string, string, number][];
  sorts: string[];
  search: string;
  editable?: string;
  statuses?: string[];
}
const listingStates = [
  "draft",
  "pending_verification",
  "published",
  "unavailable",
  "expired",
  "archived",
  "rejected",
];
const configurations: Record<string, Config> = {
  properties: {
    title: "Properties",
    fields: [
      ["title", "Property", 260],
      ["property_type", "Type", 180],
      ["canonical_reference", "Canonical reference", 190],
      ["lot_area", "Lot area (m²)", 140],
      ["floor_area", "Floor area (m²)", 140],
      ["archived_at", "Archived", 180],
      ["created_at", "Created", 180],
    ],
    sorts: ["title", "lot_area", "created_at"],
    search: "title",
    editable: "properties",
  },
  listings: {
    title: "Listings",
    fields: [
      ["title", "Listing", 260],
      ["property_title", "Physical property", 220],
      ["source", "Source", 180],
      ["transaction_type", "Transaction", 130],
      ["status", "Status", 180],
      ["asking_price_minor", "Asking price", 180],
      ["last_checked_at", "Last checked", 180],
      ["created_at", "Created", 180],
    ],
    sorts: ["title", "status", "asking_price_minor", "created_at"],
    search: "title",
    editable: "listings",
    statuses: listingStates,
  },
  foreclosures: {
    title: "Foreclosures",
    fields: [
      ["title", "Listing", 260],
      ["source", "Source", 180],
      ["status", "Status", 180],
      ["asking_price_minor", "Asking price", 180],
      ["last_checked_at", "Last checked", 180],
      ["created_at", "Created", 180],
    ],
    sorts: ["title", "status", "asking_price_minor", "created_at"],
    search: "title",
    editable: "listings",
    statuses: listingStates,
  },
  auctions: {
    title: "Auctions",
    fields: [
      ["title", "Listing", 260],
      ["institution", "Institution", 220],
      ["minimum_bid_minor", "Minimum bid", 180],
      ["deadline_at", "Next deadline", 190],
      ["status", "Listing status", 170],
      ["created_at", "Created", 180],
    ],
    sorts: ["institution", "minimum_bid_minor", "deadline_at", "created_at"],
    search: "title",
    editable: "listings",
    statuses: listingStates,
  },
  "property-types": {
    title: "Property types",
    fields: [
      ["name", "Name", 240],
      ["key", "Key", 220],
      ["category", "Category", 160],
      ["active", "Active", 100],
      ["created_at", "Created", 180],
    ],
    sorts: ["name", "created_at"],
    search: "name",
    editable: "property-types",
  },
  sources: {
    title: "Listing sources",
    fields: [
      ["name", "Name", 220],
      ["website_url", "Website", 300],
      ["reuse_authorization", "Reuse authorization", 360],
      ["active", "Active", 100],
      ["created_at", "Created", 180],
    ],
    sorts: ["name", "created_at"],
    search: "name",
    editable: "sources",
  },
  features: {
    title: "Property features",
    fields: [
      ["name", "Name", 240],
      ["key", "Key", 220],
      ["active", "Active", 100],
      ["created_at", "Created", 180],
    ],
    sorts: ["name", "created_at"],
    search: "name",
    editable: "features",
  },
  locations: {
    title: "Locations",
    fields: [
      ["name", "Name", 240],
      ["level", "Level", 140],
      ["psgc_code", "PSGC code", 180],
      ["revision_date", "Revision", 170],
      ["official_source_url", "Official source", 320],
    ],
    sorts: ["name", "level", "psgc_code"],
    search: "name",
    editable: "locations",
  },
  "listing-verification": {
    title: "Listing verification",
    fields: [
      ["title", "Listing", 280],
      ["status", "Status", 180],
      ["last_checked_at", "Last checked", 190],
      ["original_url", "Original source", 320],
      ["created_at", "Created", 180],
    ],
    sorts: ["status", "last_checked_at", "created_at"],
    search: "title",
    editable: "listings",
    statuses: listingStates,
  },
  "reported-listings": {
    title: "Reported listings",
    fields: [
      ["title", "Listing", 260],
      ["category", "Reported issue", 170],
      ["statement", "Report", 350],
      ["status", "Status", 140],
      ["review_reason", "Review reason", 300],
      ["created_at", "Reported", 190],
    ],
    sorts: ["category", "status", "created_at"],
    search: "title",
    statuses: ["pending", "resolved", "dismissed"],
  },
  "listing-history": {
    title: "Listing history",
    fields: [
      ["title", "Listing", 260],
      ["event", "Event", 120],
      ["previous_status", "Previous status", 170],
      ["status", "Status", 170],
      ["amount_minor", "Asking price", 180],
      ["reason", "Reason", 300],
      ["recorded_at", "Recorded", 190],
    ],
    sorts: ["recorded_at", "event"],
    search: "title",
    statuses: listingStates,
  },
};
function display(value: unknown, field: string): string {
  if (value == null) return "Unknown";
  if (field.endsWith("_minor")) return moneyLabel(value as number | string);
  if (field.endsWith("_at") || field === "revision_date")
    return new Intl.DateTimeFormat("en-PH", {
      timeZone: "Asia/Manila",
      dateStyle: "medium",
      ...(field.endsWith("_at") ? { timeStyle: "short" as const } : {}),
    }).format(new Date(String(value)));
  if (typeof value === "boolean") return value ? "Yes" : "No";
  return String(value).replaceAll("_", " ");
}
export function CatalogResource({ resource }: { resource: string }) {
  const config = configurations[resource]!;
  const session = useSession();
  const permissions = session.session?.user?.permissions ?? [];
  const [q, setQ] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [selected, setSelected] = useState<Row | null>(null);
  const [create, setCreate] = useState(false);
  const [revision, setRevision] = useState(0);
  const [selection, setSelection] = useState<string[]>([]);
  const [bulk, setBulk] = useState(false);
  const load = useCallback(
    async (
      request: GridRequest,
      signal: AbortSignal,
    ): Promise<GridPage<Row>> => {
      const params = new URLSearchParams({
        page: String(request.page),
        per_page: String(request.perPage),
      });
      const filter = request.filter.items[0];
      if (search || filter?.value)
        params.set("q", String(filter?.value ?? search));
      if (status) params.set("status", status);
      const sort = request.sort[0];
      if (sort?.sort) {
        params.set("sort", sort.field);
        params.set("direction", sort.sort);
      }
      const response = await api<{
        data: Row[];
        pagination: { total: null; has_more: boolean };
      }>(`/admin/catalog/${resource}?${params}`, { signal });
      return {
        rows: response.data,
        total: -1,
        hasNextPage: response.pagination.has_more,
      };
    },
    [resource, search, status],
  );
  const columns: GridColDef<Row>[] = config.fields.map(
    ([field, headerName, width]) => ({
      field,
      headerName,
      width,
      sortable: config.sorts.includes(field),
      filterable: field === config.search,
      filterOperators: getGridStringOperators().filter(
        (operator) => operator.value === "contains",
      ),
      valueFormatter: (value) => display(value, field),
    }),
  );
  columns.push({
    field: "actions",
    headerName: "Manage",
    width: 110,
    sortable: false,
    filterable: false,
    renderCell: (params) => (
      <Button onClick={() => setSelected(params.row)}>View</Button>
    ),
  });
  const mayCreate =
    config.editable &&
    permissions.includes(
      ["properties", "listings"].includes(config.editable)
        ? "catalog.manage"
        : "catalog.taxonomy",
    );
  const canBulk =
    ["listings", "foreclosures", "auctions", "listing-verification"].includes(
      resource,
    ) &&
    permissions.includes("catalog.bulk") &&
    permissions.includes("catalog.manage");
  return (
    <Stack spacing={3}>
      <Stack direction="row" sx={{alignItems:"center",justifyContent:"space-between"}}>
        <Typography component="h1" variant="h1">
          {config.title}
        </Typography>
        {mayCreate && (
          <Button variant="contained" onClick={() => setCreate(true)}>
            Create{" "}
            {config.editable === "properties"
              ? "property"
              : config.editable === "listings"
                ? "listing"
                : resource === "locations"
                  ? "location"
                  : resource === "sources"
                    ? "source"
                    : resource === "features"
                      ? "feature"
                      : "property type"}
          </Button>
        )}
      </Stack>
      {["property-types", "sources", "features"].includes(resource) && (
        <Stack direction="row" spacing={2}>
          <Button component={Link} href="/property-types">
            Property types
          </Button>
          <Button component={Link} href="/catalog-sources">
            Listing sources
          </Button>
          <Button component={Link} href="/property-features">
            Property features
          </Button>
        </Stack>
      )}
      <Stack
        component="form"
        direction={{ xs: "column", md: "row" }}
        spacing={2}
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(q);
          setRevision((old) => old + 1);
        }}
      >
        <TextField
          label={
            config.search === "title" ? "Search by title" : "Search by name"
          }
          size="small"
          value={q}
          onChange={(event) => setQ(event.target.value)}
        />
        {config.statuses && (
          <TextField
            label="Status"
            select
            value={status}
            size="small"
            slotProps={{ select: { native: true } }}
            onChange={(event) => {
              setStatus(event.target.value);
              setRevision((old) => old + 1);
            }}
          >
            <option value="">All statuses</option>
            {config.statuses.map((value) => (
              <option key={value} value={value}>
                {value.replaceAll("_", " ")}
              </option>
            ))}
          </TextField>
        )}
        <Button type="submit" variant="outlined">
          Apply filters
        </Button>
        {canBulk && (
          <Button disabled={!selection.length} onClick={() => setBulk(true)}>
            Bulk action ({selection.length}/100)
          </Button>
        )}
      </Stack>
      <ServerGrid<Row>
        key={`${resource}-${revision}`}
        resource={`catalog-${resource}-${revision}-${search}-${status}`}
        columns={columns}
        allowedFields={[...config.sorts, config.search]}
        load={load}
        selectedIds={canBulk ? selection : undefined}
        onSelect={
          canBulk ? (ids) => setSelection(ids.slice(0, 100)) : undefined
        }
      />
      <Dialog
        open={create || !!selected}
        onClose={() => {
          setCreate(false);
          setSelected(null);
        }}
        fullWidth
        maxWidth="md"
      >
        <DialogTitle>{create ? "Create record" : "Record details"}</DialogTitle>
        <DialogContent>
          <CatalogDetails
            key={selected?.id ?? "new"}
            resource={resource}
            row={selected}
            create={create}
            onClose={() => {
              setCreate(false);
              setSelected(null);
            }}
            onSaved={() => {
              setRevision((old) => old + 1);
              setSelection([]);
            }}
          />
        </DialogContent>
      </Dialog>
      {bulk && (
        <BulkDialog
          ids={selection}
          onClose={() => setBulk(false)}
          onDone={() => {
            setSelection([]);
            setRevision((old) => old + 1);
          }}
        />
      )}
    </Stack>
  );
}
function CatalogDetails({
  resource,
  row,
  create,
  onClose,
  onSaved,
}: {
  resource: string;
  row: Row | null;
  create: boolean;
  onClose: () => void;
  onSaved: () => void;
}) {
  const editable = configurations[resource]!.editable;
  const detailResources = [
    "properties",
    "listings",
    "foreclosures",
    "auctions",
    "listing-verification",
  ];
  const result = useApiData<ApiSuccess<Row>>(
    !create && row && detailResources.includes(resource)
      ? `/admin/catalog/${resource}/${row.id}`
      : null,
  );
  const initial = create
    ? resource === "auctions"
      ? { transaction_type: "auction" }
      : resource === "foreclosures"
        ? { foreclosed: true }
        : {}
    : detailResources.includes(resource)
      ? result.data?.data
      : row;
  if (!create && detailResources.includes(resource) && !result.ready)
    return <Typography>Loading details…</Typography>;
  if (result.error) return <Alert severity="error">{result.error}</Alert>;
  if (editable && initial)
    return (
      <CatalogEditor
        resource={editable}
        initial={initial}
        onSaved={onSaved}
        onClose={onClose}
      />
    );
  if (resource === "reported-listings" && row)
    return (
      <ReportDetails
        row={row}
        onDone={() => {
          onSaved();
          onClose();
        }}
      />
    );
  return (
    <Box component="dl">
      {Object.entries(row ?? {}).map(([name, value]) => (
        <Box key={name} sx={{ mb: 2 }}>
          <Typography component="dt" variant="subtitle2">
            {name.replaceAll("_", " ")}
          </Typography>
          <Typography
            component="dd"
            sx={{ m: 0, whiteSpace: "pre-wrap", overflowWrap: "anywhere" }}
          >
            {display(value, name)}
          </Typography>
        </Box>
      ))}
    </Box>
  );
}
function ReportDetails({ row, onDone }: { row: Row; onDone: () => void }) {
  const session = useSession();
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  async function review(status: string) {
    setPending(true);
    try {
      await api(`/admin/catalog/reports/${row.id}/review`, {
        method: "POST",
        body: JSON.stringify({ status, reason }),
      });
      onDone();
    } catch (error) {
      setError(errorMessage(error));
    } finally {
      setPending(false);
    }
  }
  return (
    <Stack spacing={2}>
      <Typography variant="h2">{String(row.title)}</Typography>
      <Typography>
        {String(row.category)} · {String(row.status)}
      </Typography>
      <Typography sx={{ whiteSpace: "pre-wrap" }}>
        {String(row.statement)}
      </Typography>
      {row.review_reason != null && (
        <Typography>{String(row.review_reason)}</Typography>
      )}
      {row.status === "pending" &&
        session.session?.user?.permissions.includes("catalog.verify") && (
          <>
            <TextField
              label="Administrative reason"
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              required
              multiline
            />
            <Stack direction="row" spacing={2}>
              <Button
                disabled={pending}
                onClick={() => void review("resolved")}
              >
                Resolve report
              </Button>
              <Button
                disabled={pending}
                onClick={() => void review("dismissed")}
              >
                Dismiss report
              </Button>
            </Stack>
          </>
        )}
      {error && <Alert severity="error">{error}</Alert>}
    </Stack>
  );
}
function BulkDialog({
  ids,
  onClose,
  onDone,
}: {
  ids: string[];
  onClose: () => void;
  onDone: () => void;
}) {
  const [status, setStatus] = useState("archived");
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const [batch, setBatch] = useState("");
  const [pending, setPending] = useState(false);
  const [key] = useState(() => crypto.randomUUID());
  const data = useApiData<
    ApiSuccess<{ status: string; processed_count: number }>
  >(batch ? `/admin/catalog/batches/${batch}` : null);
  useEffect(() => {
    if (!batch || data.data?.data.status !== "pending") return;
    const timer = setInterval(data.reload, 5000);
    return () => clearInterval(timer);
  }, [batch, data.data?.data.status, data.reload]);
  return (
    <Dialog open onClose={onClose} fullWidth>
      <DialogTitle>Bulk listing action</DialogTitle>
      <DialogContent>
        <Stack spacing={2}>
          <Typography>
            {ids.length} explicitly selected listings. All changes are checked
            and applied together by a background job.
          </Typography>
          {!batch && (
            <>
              <TextField
                label="Target status"
                select
                value={status}
                slotProps={{ select: { native: true } }}
                onChange={(e) => setStatus(e.target.value)}
              >
                {listingStates.map((value) => (
                  <option key={value} value={value}>
                    {value.replaceAll("_", " ")}
                  </option>
                ))}
              </TextField>
              <TextField
                label="Administrative reason"
                multiline
                required
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
              <Button
                disabled={pending}
                onClick={async () => {
                  setPending(true);
                  try {
                    const result = await api<ApiSuccess<{ id: string }>>(
                      "/admin/catalog/batches",
                      {
                        method: "POST",
                        body: JSON.stringify({
                          listing_ids: ids,
                          status,
                          reason,
                          idempotency_key: key,
                        }),
                      },
                    );
                    setBatch(result.data.id);
                  } catch (error) {
                    setError(errorMessage(error));
                  } finally {
                    setPending(false);
                  }
                }}
              >
                Queue bulk action
              </Button>
            </>
          )}
          {batch && (
            <>
              <Typography role="status">
                Batch status: {data.data?.data.status ?? "Loading"}. Processed:{" "}
                {data.data?.data.processed_count ?? 0}.
              </Typography>
              {data.data?.data.status === "failed" && (
                <Alert severity="warning">
                  No changes were applied. Check current permissions and listing
                  states before submitting another operation.
                </Alert>
              )}
              <Button onClick={data.reload}>Refresh batch status</Button>
              <Button
                onClick={() => {
                  onDone();
                  onClose();
                }}
              >
                Close and refresh records
              </Button>
            </>
          )}
          {(error || data.error) && (
            <Alert severity="error">{error || data.error}</Alert>
          )}
        </Stack>
      </DialogContent>
    </Dialog>
  );
}
