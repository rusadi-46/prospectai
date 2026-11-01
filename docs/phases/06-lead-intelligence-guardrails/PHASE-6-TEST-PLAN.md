# Phase 6 Test Plan

## Required feature tests

- Score is deterministic for identical database signals.
- Score never exceeds 100 and priority band matches thresholds.
- Lead from another workspace returns 404.
- Funnel metrics are scoped to workspace.
- Unknown skill returns 422 and does not call AI.
- Missing skill input returns validation error.
- Input over configured size is blocked.
- Daily skill limit is enforced.
- Invalid provider JSON / missing output keys are rejected.
- Output with hard-block guarantee language is blocked.
- Generic filler and numeric claims produce warnings / human review.
- Skill endpoint never creates a campaign message or sends email.
- Unauthenticated users cannot call skill or intelligence routes.

## Staging checklist

1. Configure a dedicated low-privilege AI key and provider spending limit.
2. Run migrations on a database backup / staging PostgreSQL.
3. Refresh scores for a small test set and compare score evidence.
4. Execute each skill using synthetic data with no personal information.
5. Test prompt injection text embedded in lead facts and inbound replies.
6. Confirm `ai_guardrail_events` contains decision metadata but no full prompt.
7. Verify API rate limits and access control.
