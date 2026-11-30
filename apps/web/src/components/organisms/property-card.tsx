import Image from "next/image";
import Link from "next/link";
export interface PropertyCardData {
  href: string;
  title: string;
  location: string;
  priceLabel: string;
  image?: { src: string; alt: string };
}
export function PropertyCard({ property }: { property: PropertyCardData }) {
  return (
    <article className="property-card">
      {property.image && (
        <Image
          src={property.image.src}
          alt={property.image.alt}
          width={640}
          height={420}
        />
      )}
      <div>
        <h3>
          <Link href={property.href}>{property.title}</Link>
        </h3>
        <p>{property.location}</p>
        <p>{property.priceLabel}</p>
      </div>
    </article>
  );
}
