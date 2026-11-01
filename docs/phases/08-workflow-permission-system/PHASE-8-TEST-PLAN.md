# Phase 8 Test Plan

- User without permission receives 403 for each protected operation.
- User cannot access workflow or approval from another workspace.
- Workflow creation rejects unregistered skill keys and provider IDs.
- Workflow run stops after first generated step and creates pending approval.
- Workflow runner cannot send email or mutate CRM.
- Rejected or approved approval cannot be decided twice.
- Prompt versions cannot be edited in place; activation leaves exactly one active version per workspace/key.
- Budget setting rejects negative values and unsupported currencies.
- Provider fallback ignores unregistered providers and fails closed.
- Concurrent workflow run/approval tests verify row locking and idempotency.
- Budget enforcement must be tested after usage recorder is integrated into all active AI provider adapters.
