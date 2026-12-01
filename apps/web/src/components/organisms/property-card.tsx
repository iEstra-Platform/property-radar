import Image from "next/image";
import Link from "next/link";
export interface PropertyCardData {
  href: string;
  title: string;
  location: string;
  priceLabel: string;
  facts?: string;
  source?: string;
  checked?: string;
  status?: string;
  children?: import("react").ReactNode;
  image?: { src: string; alt: string };
}
export function PropertyCard({ property }: { property: PropertyCardData }) {
  return (
    <article className="property-card">
      {property.image ? (
        <>
        <Image
          src={property.image.src}
          alt={property.image.alt}
          width={640}
          height={420}
          sizes="(max-width: 680px) 100vw, (max-width: 1100px) 50vw, 33vw"
          unoptimized
          loading="lazy"
        />
        {property.image.alt.startsWith("Illustrative demo image") && <p className="property-image-disclosure">Illustrative demo image</p>}
        </>
      ) : <div className="property-image-empty">Image unavailable</div>}
      <div>
        <h3>
          <Link href={property.href}>{property.title}</Link>
        </h3>
        <p>{property.location}</p>
        <p className="property-price">{property.priceLabel}</p>
        {property.facts && <p>{property.facts}</p>}
        {property.status && <p>{property.status.replaceAll("_", " ")}</p>}
        {property.source && (
          <p className="property-provenance">
            {property.source} · Last checked {property.checked ?? "unknown"}
          </p>
        )}
        {property.children}
      </div>
    </article>
  );
}
