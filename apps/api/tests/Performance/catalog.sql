-- Development-only scale fixtures. Verify plans in propertyradar_test or browser-test DB; always roll back.
\set ON_ERROR_STOP on
DO $$ BEGIN
  IF current_database() NOT IN ('propertyradar_test', 'propertyradar_browser_test') THEN
    RAISE EXCEPTION 'Catalog performance fixtures require an isolated test database';
  END IF;
END $$;
BEGIN;
INSERT INTO users (public_id, name, email, password, created_at, updated_at)
VALUES ('7aaaaaaaaaaaaaaaaaaaaaaaaa', 'Catalog performance fixture', 'catalog-performance@fixture.example.test', 'disabled-fixture', NOW(), NOW());
INSERT INTO geography_regions (name) VALUES ('Catalog performance fixture region');
INSERT INTO geography_cities (region_id,name)
SELECT id,'Catalog performance fixture city' FROM geography_regions WHERE name='Catalog performance fixture region';
INSERT INTO property_sources (name,website_url,reuse_authorization,active)
VALUES ('Catalog performance fixture source','https://example.test','Test-only performance rows.',true);
INSERT INTO properties (public_id,canonical_reference,slug,title,property_type_id,lot_area,floor_area,bedrooms,bathrooms,created_by)
SELECT '6'||lpad(i::text,25,'0'),'catalog-performance-'||i,'catalog-performance-'||i,
  CASE WHEN i=5000 THEN 'Catalog performance needle fixture' ELSE 'Catalog performance fixture '||i END,
  (SELECT id FROM property_types WHERE key='house-and-lot'),120,80,2,1,
  (SELECT id FROM users WHERE email='catalog-performance@fixture.example.test')
FROM generate_series(1,10000) i;
INSERT INTO property_locations (property_id,region_id,city_id,coordinate_precision,coordinate_confidence,public_point)
SELECT p.id,g.id,c.id,'approximate',0.8,
  ST_SetSRID(ST_MakePoint(123.8854+(p.id%100)*0.0001,10.3157+(p.id%100)*0.0001),4326)
FROM properties p CROSS JOIN geography_regions g CROSS JOIN geography_cities c
WHERE p.canonical_reference LIKE 'catalog-performance-%' AND g.name='Catalog performance fixture region' AND c.name='Catalog performance fixture city';
INSERT INTO property_listings (public_id,property_id,source_id,external_reference,original_url,title,transaction_type,status,asking_price_minor,last_checked_at,published_at,created_by,verified_property_revision)
SELECT '5'||lpad(i::text,25,'0'),p.id,s.id,'catalog-performance-ad-'||i,'https://example.test/catalog-performance/'||i,
  'Catalog performance offer '||i,'sale','published',100000000+i,NOW(),NOW(),
  (SELECT id FROM users WHERE email='catalog-performance@fixture.example.test'),1
FROM generate_series(1,10000) i
JOIN properties p ON p.canonical_reference='catalog-performance-'||i::text
CROSS JOIN property_sources s WHERE s.name='Catalog performance fixture source';
ANALYZE property_listings;
ANALYZE properties;
ANALYZE property_locations;
EXPLAIN (ANALYZE, BUFFERS)
SELECT l.public_id,p.slug,l.title,l.asking_price_minor,loc.city_id
FROM property_listings l
JOIN properties p ON p.id=l.property_id
JOIN property_types t ON t.id=p.property_type_id
JOIN property_sources s ON s.id=l.source_id
JOIN property_locations loc ON loc.property_id=p.id
WHERE l.status='published' AND l.transaction_type='sale' AND t.active AND s.active
 AND p.archived_at IS NULL AND loc.city_id=(SELECT id FROM geography_cities WHERE name='Catalog performance fixture city')
 AND l.asking_price_minor IS NOT NULL AND l.price_sort BETWEEN 100000000 AND 100001000
 AND l.verified_property_revision=p.revision
ORDER BY l.price_sort,l.id LIMIT 25;
EXPLAIN (ANALYZE, BUFFERS)
SELECT p.slug,ST_X(loc.public_point),ST_Y(loc.public_point)
FROM property_locations loc JOIN properties p ON p.id=loc.property_id
WHERE loc.public_point && ST_MakeEnvelope(123.8894,10.3197,123.8902,10.3205,4326)
ORDER BY p.id DESC LIMIT 200;
ROLLBACK;
