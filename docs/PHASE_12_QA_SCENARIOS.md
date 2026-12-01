# Phase 12 QA scenarios

| Scenario | Preconditions | Expected | Result |
| --- | --- | --- | --- |
| Unsafe database target | Default test configuration or production environment | Demo guard refuses the operation | Passed in isolated feature test |
| Identity seed and repeat | Isolated test database with test-only guard | 15 tracked users; repeat does not duplicate | Passed in isolated feature test |
| Cleanup with manual data | Isolated test database, manual owner/user and one referenced fixture | Preview changes nothing; eligible fixtures removed; related and manual users remain | Passed in isolated feature test |
| Local small seed and cleanup | Explicitly enabled local database | 15 registered users removed; existing records preserved | Passed for user, property, listing and transaction counts |
| Local standard identity batch | Explicitly enabled local database | 100 registered users; repeat is idempotent | Passed; no owner persona because no prior owner existed |
| Demo administrator MFA | Seeded privileged account | Existing MFA setup required before Console access | Password hash, privileged role and pending enrollment verified; interactive enrollment not yet tested for this dataset |
| Populated public catalog and condos | Standard data from those domains | Fictional listings and developments displayed | Blocked: generators not implemented |
| Simulated billing | Demo payment simulator | Verified events update billing and balanced ledger | Blocked: simulator not implemented |
| Standard visual and performance review | Complete standard dataset | Screenshots and measured query plans | Blocked: complete dataset not implemented |

Do not infer support for unfinished workflows from this matrix. Earlier phase acceptance gaps remain open.
