import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { moneyLabel } from "@propertyradar/validation";
import type { PublicDevelopment } from "../../services/public-data";

export function DevelopmentCard({ item, children }: { item: PublicDevelopment; children?: ReactNode }) {
  const price = item.min_verified_price_minor == null ? "Price not disclosed" : `${moneyLabel(item.min_verified_price_minor)}${item.max_verified_price_minor != null && item.max_verified_price_minor !== item.min_verified_price_minor ? ` – ${moneyLabel(item.max_verified_price_minor)}` : ""}`;
  const checked = item.last_verified_at ? new Intl.DateTimeFormat("en-PH", { dateStyle: "medium", timeZone: "Asia/Manila" }).format(new Date(item.last_verified_at)) : "Unknown";
  return <article className="condo-card"><Link href={`/condos/${item.slug}`} className="condo-card-link">
    {item.thumbnail_id ? <><Image src={item.thumbnail_id} alt={item.thumbnail_alt ?? ""} width={680} height={390} sizes="(max-width: 680px) 100vw, (max-width: 1000px) 50vw, 33vw" unoptimized loading="lazy"/>{item.thumbnail_alt?.startsWith("Illustrative demo image") && <p className="property-image-disclosure">Illustrative demo image</p>}</> : <div className="condo-image-empty">Project image unavailable</div>}
    <div className="condo-card-body"><p className="eyebrow">{item.developer}</p><h2>{item.name}</h2><p>{[item.city,item.address].filter(Boolean).join(" · ") || "Location not specified"}</p><strong>{price}</strong><dl><div><dt>Status</dt><dd>{item.status.replaceAll("_", " ")}</dd></div><div><dt>Unit types</dt><dd>{item.available_unit_type_count ?? "Unknown"}</dd></div><div><dt>Turnover</dt><dd>{item.turnover_summary ?? item.target_turnover_at ?? "Unknown"}</dd></div><div><dt>Last verified</dt><dd>{checked}</dd></div></dl>{item.status_source && <p className="property-provenance">Source: {item.status_source}</p>}</div>
  </Link>{children}</article>;
}
