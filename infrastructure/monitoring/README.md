# Foundation health and operations

Gateway liveness: `/api/v1/health`; API readiness: `/api/v1/ready` probes PostgreSQL and Redis using timeouts. Readiness returns 503 without connection details. Frontend `/health` endpoints support independent probes. Docker checks Postgres, Redis, Horizon supervisor, scheduler process, expiring Python heartbeat, object storage and mail readiness.

Request IDs are generated server-side and attached to JSON envelopes, headers and structured logging context. Logs go to stderr; never log request bodies, cookies, credentials, tokens or financial details. Scheduler health is process liveness, not proof of successful scheduled work. Horizon snapshots are scheduled every five minutes. The Horizon dashboard is denied until administrator authentication and MFA exist.

Deployment phase must add external uptime alerting, queue latency/failure alerts, scheduled-task completion monitoring, centralized redacted logs, backups and restore drills. Do not expose the local stack publicly.
