# Administration

Owns immutable audit persistence, bounded cross-platform read queries and permission-protected administrative HTTP orchestration. User and organization mutations call Identity Application actions; Administration never writes Identity tables directly. Audit implements Identity's SecurityAudit contract, bound at the root composition provider. Chronological grids use date-scoped cursors and other grids use bounded count-free offset pagination. No edit/delete audit API exists.
