-- Development fixtures only; all inserted records are rolled back.
\set ON_ERROR_STOP on
DO $$ BEGIN
  IF current_database() NOT IN ('propertyradar_test', 'propertyradar_browser_test') THEN
    RAISE EXCEPTION 'Performance fixtures require an isolated test database';
  END IF;
END $$;
BEGIN;
INSERT INTO users (public_id, name, email, password, created_at, updated_at)
SELECT '9' || lpad(i::text,25,'0'),
  CASE WHEN i=5000 THEN 'Performance Needle fixture' ELSE 'Performance fixture ' || i END,
  'performance-' || i || '@fixture.example.test', 'disabled-performance-fixture',
  NOW() - (i || ' minutes')::interval, NOW()
FROM generate_series(1,10000) i;
INSERT INTO audit_events (public_id, action, target_type, target_id, occurred_at, previous_values, new_values, context)
SELECT '8' || lpad(i::text,25,'0'), 'fixture.performance', 'user', '9' || lpad(i::text,25,'0'),
  NOW() - (i || ' minutes')::interval, '{}', '{}', '{"channel":"isolated-performance-fixture"}'
FROM generate_series(1,50000) i;
ANALYZE users;
ANALYZE audit_events;
EXPLAIN (ANALYZE, BUFFERS)
SELECT u.public_id, u.name, u.email, u.status, u.created_at,
  (SELECT COUNT(*) FROM organization_members m WHERE m.user_id=u.id) AS organization_count,
  (SELECT string_agg(r.name, ', ' ORDER BY r.name) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id) AS role_names
FROM users u WHERE u.name ILIKE '%Needle%' OR u.email ILIKE '%Needle%'
ORDER BY u.created_at DESC,u.id DESC LIMIT 26;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, public_id, action, target_type, target_id, occurred_at
FROM audit_events
WHERE occurred_at >= NOW() - interval '14 days' AND occurred_at <= NOW()
ORDER BY occurred_at DESC,id DESC LIMIT 26;
ROLLBACK;
