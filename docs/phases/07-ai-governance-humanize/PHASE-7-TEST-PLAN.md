# Phase 7 Test Plan

- Humanize preserves source facts and flags claims needing review.
- Humanize rejects empty/oversized draft and invalid evidence references.
- Humanize does not persist draft or send email.
- Humanize handles provider timeout, HTTP errors and malformed JSON.
- Governance endpoints require authentication and workspace scope.
- Usage recorder computes cost only when both rates are configured.
- Red-team endpoint returns static smoke-test status and explicit limitation notice.
- Verify rate limits.
- Test PostgreSQL migrations and daily aggregation in staging.
- Confirm no API key or full prompt is written to logs.
