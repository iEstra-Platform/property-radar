"use client";
import { useState } from "react";
import Link from "next/link";
import { useForm, useWatch, Controller } from "react-hook-form";
import {
  Alert,
  Box,
  Button,
  Checkbox,
  FormControlLabel,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { api, ApiClientError, errorMessage } from "@propertyradar/api-client";
import { useApiData, useSession } from "@propertyradar/api-client/react";
import { minorToPeso, pesoToMinor } from "@propertyradar/validation";
import type {
  ApiSuccess,
  AuctionSchedule,
  CatalogOption,
} from "@propertyradar/shared-types";
import { EntityPicker, FeaturePicker } from "./entity-picker";
type Row = Record<string, unknown>;
type Kind =
  | "text"
  | "number"
  | "money"
  | "checkbox"
  | "textarea"
  | "datetime"
  | "date"
  | "select"
  | "lookup";
interface Field {
  name: string;
  label: string;
  kind?: Kind;
  required?: boolean;
  options?: string[];
  resource?: string;
  helper?: string;
}
const propertyFields: Field[] = [
  { name: "title", label: "Property name", required: true },
  {
    name: "canonical_reference",
    label: "Canonical property reference",
    required: true,
    helper:
      "A stable unique reference for the physical property; search existing properties before creating another.",
  },
  {
    name: "property_type_id",
    label: "Property type",
    kind: "lookup",
    resource: "types",
    required: true,
  },
  {
    name: "place_id",
    label: "City, municipality or barangay",
    kind: "lookup",
    resource: "locations",
    required: true,
  },
  { name: "lot_area", label: "Lot area (m²)", kind: "number" },
  { name: "floor_area", label: "Floor area (m²)", kind: "number" },
  { name: "bedrooms", label: "Bedrooms", kind: "number" },
  { name: "bathrooms", label: "Bathrooms", kind: "number" },
  {
    name: "private_address",
    label: "Private address",
    kind: "textarea",
    helper: "Encrypted; never returned by public APIs.",
  },
  { name: "latitude", label: "Private latitude", kind: "number" },
  { name: "longitude", label: "Private longitude", kind: "number" },
  {
    name: "coordinate_precision",
    label: "Publication precision",
    kind: "select",
    options: ["unknown", "approximate", "exact"],
    required: true,
  },
  {
    name: "coordinate_confidence",
    label: "Coordinate confidence (0–1)",
    kind: "number",
  },
  {
    name: "publication_authorization",
    label: "Exact location publication authorization",
    kind: "textarea",
    helper:
      "Required for exact coordinates. Approximate coordinates are generalized on the server.",
  },
];
const listingFields: Field[] = [
  {
    name: "property_id",
    label: "Existing physical property",
    kind: "lookup",
    resource: "properties",
    required: true,
  },
  {
    name: "source_id",
    label: "Authorized listing source",
    kind: "lookup",
    resource: "sources",
    required: true,
  },
  {
    name: "contact_user_id",
    label: "Listing contact account",
    kind: "lookup",
    resource: "users",
  },
  {
    name: "external_reference",
    label: "Source advertisement reference",
    required: true,
  },
  {
    name: "original_url",
    label: "Original source URL",
    required: true,
    helper: "Must be an HTTPS URL belonging to the selected source.",
  },
  { name: "title", label: "Listing title", required: true },
  { name: "description", label: "Description", kind: "textarea" },
  {
    name: "transaction_type",
    label: "Transaction",
    kind: "select",
    options: ["sale", "rent", "auction"],
    required: true,
  },
  {
    name: "asking_price_minor",
    label: "Asking price (₱)",
    kind: "money",
    helper: "Leave unknown prices blank. Use at most two decimal places.",
  },
  {
    name: "rental_period",
    label: "Rental period (rent listings only)",
    kind: "select",
    options: ["day", "week", "month", "year"],
    helper: "Leave blank when the rental period is unknown.",
  },
  {
    name: "expires_at",
    label: "Listing expiry (Asia/Manila)",
    kind: "datetime",
  },
  ...(
    [
      "foreclosed",
      "bank_acquired",
      "government_acquired",
      "resale",
      "distressed",
    ] as const
  ).map((name) => ({
    name,
    label: name.replaceAll("_", " "),
    kind: "checkbox" as const,
  })),
  { name: "distress_evidence_url", label: "Distressed sale evidence URL" },
];
const contactFields: Field[] = [
  { name: "contact.name", label: "Contact name" },
  { name: "contact.email", label: "Contact email" },
  { name: "contact.phone", label: "Contact phone" },
  {
    name: "contact.publication_authorized",
    label: "Contact publication is authorized",
    kind: "checkbox",
  },
];
const terms = (prefix: string): Field[] => [
  {
    name: `${prefix}.institution`,
    label: "Bank or institution",
    required: true,
  },
  ...(prefix === "asset"
    ? [
        { name: "asset.inventory_reference", label: "Inventory reference" },
        {
          name: "asset.occupancy_status",
          label: "Occupancy",
          kind: "select" as const,
          options: ["unknown", "occupied", "vacant"],
          required: true,
        },
        { name: "asset.property_condition", label: "Property condition" },
      ]
    : [
        {
          name: "auction.minimum_bid_minor",
          label: "Minimum bid (₱)",
          kind: "money" as const,
          required: true,
        },
      ]),
  {
    name: `${prefix}.appraised_value_minor`,
    label: "Officially supplied appraised value (₱)",
    kind: "money",
  },
  {
    name: `${prefix}.appraisal_source_url`,
    label: "Official appraisal source URL",
  },
  { name: `${prefix}.payment_terms`, label: "Payment terms", kind: "textarea" },
  { name: `${prefix}.source_document_url`, label: "Source document URL" },
  {
    name: `${prefix}.restrictions`,
    label: "Known restrictions",
    kind: "textarea",
  },
];
function atPath(object: Row, path: string): unknown {
  return path
    .split(".")
    .reduce<unknown>(
      (value, key) =>
        value && typeof value === "object" ? (value as Row)[key] : undefined,
      object,
    );
}
function setPath(object: Row, path: string, value: unknown) {
  const keys = path.split(".");
  let current = object;
  keys.slice(0, -1).forEach((key) => {
    if (!current[key] || typeof current[key] !== "object") current[key] = {};
    current = current[key] as Row;
  });
  current[keys.at(-1)!] = value;
}
function localDate(value: unknown): string {
  if (!value) return "";
  const date = new Date(String(value));
  if (Number.isNaN(date.getTime())) return "";
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-CA", {
      timeZone: "Asia/Manila",
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
      hourCycle: "h23",
    })
      .formatToParts(date)
      .map((part) => [part.type, part.value]),
  );
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}
function initialValues(resource: string, initial: Row): Row {
  const values = structuredClone(initial);
  const fields = [
    ...propertyFields,
    ...listingFields,
    ...terms("asset"),
    ...terms("auction"),
  ];
  fields.forEach((field) => {
    const value = atPath(values, field.name);
    if (field.kind === "money")
      setPath(values, field.name, minorToPeso(value as number | string | null));
    if (field.kind === "datetime")
      setPath(values, field.name, localDate(value));
  });
  if (resource === "properties") values.coordinate_precision ??= "unknown";
  if (resource === "listings") {
    values.transaction_type ??= "sale";
    [
      "foreclosed",
      "bank_acquired",
      "government_acquired",
      "resale",
      "distressed",
    ].forEach((key) => (values[key] ??= false));
    values.contact ??= { publication_authorized: false };
  }
  return values;
}
export function CatalogEditor({
  resource,
  initial = {},
  onSaved,
  onClose,
}: {
  resource: string;
  initial?: Row;
  onSaved: () => void;
  onClose: () => void;
}) {
  const state = useSession();
  const permissions = state.session?.user?.permissions ?? [];
  const canManage = permissions.includes(
    resource === "properties" || resource === "listings"
      ? "catalog.manage"
      : "catalog.taxonomy",
  );
  const form = useForm<Row>({
    defaultValues: initialValues(resource, initial),
  });
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const [authRequired, setAuthRequired] = useState(false);
  const [target, setTarget] = useState("");
  const [evidence, setEvidence] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [alt, setAlt] = useState("");
  const [license, setLicense] = useState("");
  const [feedback, setFeedback] = useState("");
  const auction = initial.auction as
    | { schedules?: AuctionSchedule[] }
    | undefined;
  const [schedules, setSchedules] = useState<AuctionSchedule[]>(
    auction?.schedules?.length
      ? auction.schedules.map((schedule) => ({
          ...schedule,
          starts_at: localDate(schedule.starts_at),
          deadline_at: localDate(schedule.deadline_at),
        }))
      : [
          {
            starts_at: null,
            deadline_at: "",
            venue: null,
            status: "scheduled",
          },
        ],
  );
  const transaction = String(
    useWatch({ control: form.control, name: "transaction_type" }) ?? "sale",
  );
  const flags = useWatch({
    control: form.control,
    name: ["foreclosed", "bank_acquired", "government_acquired"],
  });
  const asset = flags.some(Boolean);
  let fields: Field[] =
    resource === "properties"
      ? propertyFields
      : resource === "listings"
        ? listingFields
        : resource === "locations"
          ? [
              { name: "name", label: "Geographic name", required: true },
              {
                name: "level",
                label: "Geographic level",
                kind: "select",
                options: ["region", "province", "city", "barangay"],
                required: true,
              },
              {
                name: "parent_id",
                label: "Parent region, province or city",
                kind: "lookup",
                resource: "locations",
              },
              { name: "psgc_code", label: "Official 10-digit PSGC code" },
              { name: "official_source_url", label: "Official PSA source URL" },
              {
                name: "revision_date",
                label: "PSGC revision date",
                kind: "date",
              },
            ]
          : [
              { name: "name", label: "Name", required: true },
              ...(resource !== "sources"
                ? [{ name: "key", label: "Stable key", required: true }]
                : [
                    {
                      name: "website_url",
                      label: "Source website URL",
                      required: true,
                    },
                    {
                      name: "reuse_authorization",
                      label: "Commercial reuse authorization",
                      kind: "textarea" as const,
                      required: true,
                    },
                  ]),
              ...(resource === "property-types"
                ? [
                    {
                      name: "category",
                      label: "Category",
                      kind: "select" as const,
                      options: ["residential", "land", "commercial"],
                      required: true,
                    },
                  ]
                : []),
              { name: "active", label: "Active", kind: "checkbox" },
            ];
  if (resource === "listings")
    fields = [
      ...fields,
      ...contactFields,
      ...(asset ? terms("asset") : []),
      ...(transaction === "auction" ? terms("auction") : []),
    ];
  async function perform(
    path: string,
    body: Row,
    method = "POST",
    close = true,
  ) {
    setError("");
    setPending(true);
    try {
      await api(path, { method, body: JSON.stringify(body) });
      if (close) {
        onSaved();
        onClose();
      } else setFeedback("Saved.");
    } catch (error) {
      setError(errorMessage(error));
      setAuthRequired(
        error instanceof ApiClientError &&
          error.code === "recent_auth_required",
      );
    } finally {
      setPending(false);
    }
  }
  async function submit(values: Row) {
    try {
      const body: Row = {};
      fields.forEach((field) => {
        const raw = atPath(values, field.name);
        let value: unknown = raw ?? (field.kind === "checkbox" ? false : null);
        if (field.kind === "money") value = pesoToMinor(String(raw ?? ""));
        else if (field.kind === "number")
          value = raw === "" || raw == null ? null : Number(raw);
        else if (field.kind === "datetime")
          value = raw ? `${raw}:00+08:00` : null;
        else if (raw === "" && !field.required) value = null;
        setPath(body, field.name, value);
      });
      body.reason = values.reason;
      if (resource === "properties")
        body.feature_ids = values.feature_ids ?? [];
      if (resource === "listings") {
        if (!asset) body.asset = null;
        if (transaction === "auction")
          setPath(
            body,
            "auction.schedules",
            schedules.map((schedule) => ({
              ...schedule,
              starts_at: schedule.starts_at
                ? `${schedule.starts_at}:00+08:00`
                : null,
              deadline_at: `${schedule.deadline_at}:00+08:00`,
            })),
          );
        else body.auction = null;
      }
      await perform(
        `/admin/catalog/${resource}${initial.id ? `/${initial.id}` : ""}`,
        body,
        initial.id ? "PUT" : "POST",
      );
    } catch (error) {
      setError(
        error instanceof Error ? error.message : "Check the submitted data.",
      );
    }
  }
  const reason = () => {
    const value = String(form.getValues("reason") ?? "");
    if (value.trim().length < 5) {
      setError("Enter an administrative reason of at least five characters.");
      return null;
    }
    return value;
  };
  return (
    <Stack spacing={3}>
      <Typography variant="h2" component="h2">
        {initial.id ? "Manage" : "Create"}{" "}
        {resource === "listings"
          ? "listing"
          : resource === "properties"
            ? "physical property"
            : resource.replaceAll("-", " ")}
      </Typography>
      {resource === "properties" && !initial.id && (
        <Alert severity="info">
          Search Properties first. Advertisements for the same physical property
          must reference the existing record.
        </Alert>
      )}
      <Box component="form" onSubmit={form.handleSubmit(submit)}>
        <Stack spacing={2}>
          {fields.map((field) =>
            field.kind === "lookup" ? (
              <Controller
                key={field.name}
                name={field.name}
                control={form.control}
                render={({ field: input }) => (
                  <EntityPicker
                    label={field.label}
                    resource={field.resource!}
                    value={String(input.value ?? "")}
                    onChange={input.onChange}
                    disabled={
                      !canManage ||
                      (!!initial.id && field.name === "property_id")
                    }
                    required={field.required}
                  />
                )}
              />
            ) : field.kind === "checkbox" ? (
              <Controller
                key={field.name}
                name={field.name}
                control={form.control}
                render={({ field: input }) => (
                  <FormControlLabel
                    label={field.label}
                    control={
                      <Checkbox
                        checked={!!input.value}
                        disabled={!canManage}
                        onChange={(e) => input.onChange(e.target.checked)}
                      />
                    }
                  />
                )}
              />
            ) : (
              <TextField
                key={field.name}
                label={field.label}
                required={field.required}
                disabled={
                  !canManage ||
                  (resource === "locations" &&
                    !!initial.id &&
                    field.name === "level")
                }
                type={
                  field.kind === "datetime"
                    ? "datetime-local"
                    : field.kind === "date"
                      ? "date"
                      : field.kind === "number"
                        ? "number"
                        : "text"
                }
                slotProps={{
                  inputLabel: { shrink: true },
                  ...(field.kind === "select"
                    ? { select: { native: true } }
                    : {}),
                  htmlInput: {
                    ...(field.kind === "number" ? { step: "any" } : {}),
                  },
                }}
                select={field.kind === "select"}
                multiline={field.kind === "textarea"}
                minRows={field.kind === "textarea" ? 3 : undefined}
                helperText={field.helper}
                {...form.register(field.name)}
              >
                {field.kind === "select"
                  ? [
                      <option key="empty" value="">
                        Choose…
                      </option>,
                      ...(field.options ?? []).map((value) => (
                        <option key={value} value={value}>
                          {value.replaceAll("_", " ")}
                        </option>
                      )),
                    ]
                  : null}
              </TextField>
            ),
          )}
          {resource === "properties" && (
            <Controller
              name="feature_ids"
              control={form.control}
              render={({ field }) => (
                <FeaturePicker
                  value={
                    Array.isArray(field.value) ? (field.value as string[]) : []
                  }
                  onChange={field.onChange}
                  initial={(initial.feature_options ?? []) as CatalogOption[]}
                  disabled={!canManage}
                />
              )}
            />
          )}
          {resource === "listings" && transaction === "auction" && (
            <Box>
              <Typography variant="h3" component="h3">
                Auction schedules (Asia/Manila)
              </Typography>
              {schedules.map((schedule, index) => (
                <Stack
                  key={schedule.id ?? index}
                  spacing={2}
                  sx={{ my: 2, p: 2, border: 1, borderColor: "divider" }}
                >
                  <TextField
                    label={`Auction ${index + 1} starts`}
                    type="datetime-local"
                    value={schedule.starts_at ?? ""}
                    slotProps={{ inputLabel: { shrink: true } }}
                    disabled={!canManage}
                    onChange={(e) =>
                      setSchedules((old) =>
                        old.map((row, i) =>
                          i === index
                            ? { ...row, starts_at: e.target.value }
                            : row,
                        ),
                      )
                    }
                  />
                  <TextField
                    label={`Auction ${index + 1} deadline`}
                    type="datetime-local"
                    required
                    value={schedule.deadline_at}
                    slotProps={{ inputLabel: { shrink: true } }}
                    disabled={!canManage}
                    onChange={(e) =>
                      setSchedules((old) =>
                        old.map((row, i) =>
                          i === index
                            ? { ...row, deadline_at: e.target.value }
                            : row,
                        ),
                      )
                    }
                  />
                  <TextField
                    label={`Auction ${index + 1} venue`}
                    value={schedule.venue ?? ""}
                    disabled={!canManage}
                    onChange={(e) =>
                      setSchedules((old) =>
                        old.map((row, i) =>
                          i === index ? { ...row, venue: e.target.value } : row,
                        ),
                      )
                    }
                  />
                  <TextField
                    label={`Auction ${index + 1} schedule status`}
                    select
                    value={schedule.status}
                    slotProps={{ select: { native: true } }}
                    disabled={!canManage}
                    onChange={(e) =>
                      setSchedules((old) =>
                        old.map((row, i) =>
                          i === index
                            ? { ...row, status: e.target.value }
                            : row,
                        ),
                      )
                    }
                  >
                    {["scheduled", "cancelled", "completed"].map((value) => (
                      <option key={value} value={value}>
                        {value}
                      </option>
                    ))}
                  </TextField>
                  {schedules.length > 1 && canManage && (
                    <Button
                      onClick={() =>
                        setSchedules((old) => old.filter((_, i) => i !== index))
                      }
                    >
                      Remove schedule {index + 1}
                    </Button>
                  )}
                </Stack>
              ))}
              {schedules.length < 20 && canManage && (
                <Button
                  onClick={() =>
                    setSchedules((old) => [
                      ...old,
                      {
                        starts_at: null,
                        deadline_at: "",
                        venue: null,
                        status: "scheduled",
                      },
                    ])
                  }
                >
                  Add schedule
                </Button>
              )}
            </Box>
          )}
          <TextField
            label="Administrative reason"
            required
            multiline
            minRows={2}
            {...form.register("reason")}
          />
          {error && <Alert severity="error">{error}</Alert>}
          {authRequired && (
            <Button component={Link} href="/security">
              Confirm identity before retrying
            </Button>
          )}
          {feedback && <Alert severity="success">{feedback}</Alert>}
          {canManage && (
            <Button type="submit" variant="contained" disabled={pending}>
              Save{" "}
              {resource === "listings"
                ? "listing"
                : resource === "properties"
                  ? "property"
                  : "changes"}
            </Button>
          )}
        </Stack>
      </Box>
      {!!initial.id && resource === "properties" && canManage && (
        <>
          <Typography variant="h3" component="h3">
            Property media
          </Typography>
          <Typography>
            Upload authorized JPEG, PNG or WebP images (at most 5 MB and 3000
            px). Processing strips image metadata and creates display and
            thumbnail sizes.
          </Typography>
          <TextField
            label="Image file"
            type="file"
            slotProps={{
              inputLabel: { shrink: true },
              htmlInput: { accept: "image/jpeg,image/png,image/webp" },
            }}
            onChange={(e) =>
              setFile((e.target as HTMLInputElement).files?.[0] ?? null)
            }
          />
          <TextField
            label="Image description"
            value={alt}
            onChange={(e) => setAlt(e.target.value)}
          />
          <TextField
            label="Image reuse authorization"
            value={license}
            onChange={(e) => setLicense(e.target.value)}
          />
          <Button
            disabled={pending || !file}
            onClick={async () => {
              const why = reason();
              if (!file || !why) return;
              setPending(true);
              try {
                const body = new FormData();
                body.set("image", file);
                body.set("alt", alt);
                body.set("reuse_authorization", license);
                body.set("reason", why);
                await api(`/admin/catalog/properties/${initial.id}/media`, {
                  method: "POST",
                  body,
                });
                setFeedback(
                  "Image queued. Reopen this property to check processing.",
                );
              } catch (error) {
                setError(errorMessage(error));
              } finally {
                setPending(false);
              }
            }}
          >
            Upload image
          </Button>
          {Array.isArray(initial.media) &&
            initial.media.map((media: Row) => (
              <Stack key={String(media.id)} direction="row" spacing={2}>
                <Typography>
                  {String(media.alt)} · {String(media.status)}
                </Typography>
                {media.status === "ready" && (
                  <Button
                    href={`/api/v1/admin/catalog/media/${media.id}/thumb`}
                    target="_blank"
                  >
                    Preview image
                  </Button>
                )}
                {media.status !== "removed" && (
                  <Button
                    onClick={() => {
                      const why = reason();
                      if (why)
                        void perform(
                          `/admin/catalog/media/${media.id}`,
                          { reason: why },
                          "DELETE",
                        );
                    }}
                  >
                    Remove image
                  </Button>
                )}
              </Stack>
            ))}
          <Button
            color="error"
            disabled={pending}
            onClick={() => {
              const why = reason();
              if (why)
                void perform(
                  `/admin/catalog/properties/${initial.id}`,
                  { reason: why },
                  "DELETE",
                );
            }}
          >
            Archive property
          </Button>
        </>
      )}
      {!!initial.id && resource === "listings" && (
        <>
          <Typography variant="h3" component="h3">
            Status and verification
          </Typography>
          <Typography>
            Current status: {String(initial.status).replaceAll("_", " ")}. These
            actions use the saved listing.
          </Typography>
          <Button
            href={String(initial.original_url)}
            target="_blank"
            rel="noopener noreferrer"
          >
            View original source
          </Button>
          {canManage && (
            <>
              <TextField
                label="Next listing status"
                select
                value={target}
                slotProps={{ select: { native: true } }}
                onChange={(e) => setTarget(e.target.value)}
              >
                <option value="">Choose a transition…</option>
                {((initial.transitions ?? []) as string[]).map((status) => (
                  <option key={status} value={status}>
                    {status.replaceAll("_", " ")}
                  </option>
                ))}
              </TextField>
              <Button
                disabled={pending || !target}
                onClick={() => {
                  const why = reason();
                  if (why)
                    void perform(
                      `/admin/catalog/listings/${initial.id}/transition`,
                      { status: target, reason: why },
                    );
                }}
              >
                Change listing status
              </Button>
            </>
          )}
          {permissions.includes("catalog.verify") && (
            <>
              <Typography>
                A different administrator must independently verify the listing
                before publication.
              </Typography>
              <TextField
                label="Verification evidence URL"
                value={evidence}
                onChange={(e) => setEvidence(e.target.value)}
              />
              <Stack direction="row" spacing={2}>
                <Button
                  disabled={pending}
                  onClick={() => {
                    const why = reason();
                    if (why)
                      void perform(
                        `/admin/catalog/listings/${initial.id}/verify`,
                        {
                          status: "verified",
                          evidence_url: evidence,
                          reason: why,
                        },
                      );
                  }}
                >
                  Verify listing
                </Button>
                <Button
                  disabled={pending}
                  color="error"
                  onClick={() => {
                    const why = reason();
                    if (why)
                      void perform(
                        `/admin/catalog/listings/${initial.id}/verify`,
                        {
                          status: "rejected",
                          evidence_url: evidence,
                          reason: why,
                        },
                      );
                  }}
                >
                  Reject verification
                </Button>
              </Stack>
            </>
          )}
          {Array.isArray(initial.verifications) &&
            initial.verifications.map((verification: Row) => (
              <Typography key={String(verification.id)}>
                {String(verification.status)} ·{" "}
                {String(verification.checked_at)} ·{" "}
                {String(verification.reason)}
              </Typography>
            ))}
        </>
      )}
    </Stack>
  );
}
