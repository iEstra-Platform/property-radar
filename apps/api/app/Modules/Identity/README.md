# Identity

Owns users, credentials, cookie sessions, configurable roles/permissions, MFA, organizations/membership/invitations, account preferences/lifecycle and the FeatureEntitlements/SecurityAudit contracts. Application mutation actions own all writes to these tables, including changes requested through Administration. Infrastructure supplies persistence, configurable free entitlements and encrypted queued mail; Presentation supplies validated HTTP endpoints and authorization middleware. No browser token issuance or investor administrator role exists.
