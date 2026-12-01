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

export interface CatalogOption {
  id: string;
  name: string;
  level?: string;
  category?: string;
  psgc_code?: string | null;
  parent_id?: string | null;
  parent_name?: string | null;
}
export interface PropertyListing {
  id: string;
  property_id: string;
  slug: string;
  title: string;
  asking_price_minor: number | null;
  currency: string;
  transaction_type: "sale" | "rent" | "auction";
  rental_period?: "day" | "week" | "month" | "year" | null;
  status: string;
  last_checked_at: string | null;
  published_at?: string;
  property_type: string;
  lot_area: string | null;
  floor_area: string | null;
  bedrooms: number | null;
  city: string;
  barangay: string | null;
  source: string;
  thumbnail_url?: string | null;
  thumbnail_alt?: string | null;
}
export interface PropertyMedia {
  id: string;
  alt: string;
  reuse_authorization?: string;
  url: string;
  thumbnail_url?: string;
}
export interface AuctionSchedule {
  id?: string;
  starts_at: string | null;
  deadline_at: string;
  venue: string | null;
  status: string;
}
export interface AssetTerms {
  institution: string;
  occupancy_status?: string;
  property_condition?: string | null;
  payment_terms: string | null;
  source_document_url: string | null;
  restrictions: string | null;
  appraised_value_minor: number | null;
  appraisal_source_url: string | null;
}
export interface PropertyDetail extends PropertyListing {
  description: string | null;
  property_title: string;
  bathrooms: number | null;
  foreclosed: boolean;
  bank_acquired: boolean;
  government_acquired: boolean;
  resale: boolean;
  distressed: boolean;
  original_url: string;
  distress_evidence_url: string | null;
  expires_at: string | null;
  latitude: number | null;
  longitude: number | null;
  coordinate_precision: string;
  media: PropertyMedia[];
  features: { name: string; value: string | null }[];
  contact: {
    name: string | null;
    email: string | null;
    phone: string | null;
  } | null;
  asset: AssetTerms | null;
  auction:
    | (AssetTerms & {
        id: string;
        minimum_bid_minor: number;
        schedules: AuctionSchedule[];
      })
    | null;
}
export interface MapCluster {
  latitude: number;
  longitude: number;
  count: number;
  slug: string | null;
}
export interface CatalogSettings {
  map: {
    latitude: number;
    longitude: number;
    zoom: number;
    tile_url: string;
    attribution: string;
  };
}
