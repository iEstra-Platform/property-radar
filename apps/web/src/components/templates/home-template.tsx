import Link from "next/link";
import { DiscoveryForm } from "../../features/search/discovery-form";
export function HomeTemplate() {
  return (
    <>
      <section className="hero">
        <p className="eyebrow">CEBU, PHILIPPINES</p>
        <h1>
          A clearer view of
          <br />
          the property market.
        </h1>
        <p className="lead">
          Explore properties and follow condominium developments in one place.
        </p>
        <DiscoveryForm />
        <p className="availability">
          Property discovery is being prepared. Listings will appear as
          authorized sources become available.
        </p>
      </section>
      <section className="entry-section" aria-labelledby="explore-heading">
        <div className="section-heading">
          <p className="eyebrow">TWO WAYS TO EXPLORE</p>
          <h2 id="explore-heading">Find your starting point</h2>
        </div>
        <div className="entry-grid">
          <article>
            <span className="entry-number">01</span>
            <h3>PropertyRadar</h3>
            <p>
              Residential, commercial, land, and foreclosed properties. A
              focused view of available opportunities.
            </p>
            <Link href="/property-radar">
              Browse properties <span aria-hidden="true">→</span>
            </Link>
          </article>
          <article>
            <span className="entry-number">02</span>
            <h3>CondoRadar</h3>
            <p>
              New developments, pre-selling projects, construction progress, and
              ready-for-occupancy condominiums.
            </p>
            <Link href="/condo-radar">
              Explore developments <span aria-hidden="true">→</span>
            </Link>
          </article>
        </div>
      </section>
      <section className="editorial-note">
        <h2>Context before commitment.</h2>
        <p>
          Property details, development timelines, and source information will
          help you evaluate each opportunity. Coverage begins in Cebu.
        </p>
      </section>
    </>
  );
}
