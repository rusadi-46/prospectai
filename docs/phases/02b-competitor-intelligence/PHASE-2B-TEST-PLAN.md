# Phase 2B Test Plan

## Automated

- Migration runs on PostgreSQL.
- Empty benchmark returns zero competitors.
- Competitor belongs to its lead.
- Authenticated users cannot view or mutate leads outside their workspace.
- Duplicate competitor domains are rejected.
- Same-domain competitor is rejected.
- Private/reserved IPs, localhost, credentials in URLs, and non-80/443 ports are rejected.
- Redirects are revalidated and redirect count is bounded.
- Oversized/non-HTML responses are rejected.
- AI malformed JSON and provider errors are persisted as failed insight runs.

## Manual acceptance

1. Add a lead with a website and complete a Phase 2A crawl.
2. Add 1–3 public competitor websites with permission to assess them.
3. Queue benchmark and run Redis worker.
4. Confirm snapshots include title, meta description, H1 count, JSON-LD count, word count, technology signals, HTTP status, and heuristic score.
5. Confirm comparison only shows observed gaps and states missing target crawl where applicable.
6. Run AI using a configured provider and inspect provider/status/confidence.
7. Confirm no email is sent and no outreach status changes. Phase 2B does not send emails.
8. Try a lead in another workspace and confirm 404.

## Operational notes

Use `php artisan queue:failed` and `php artisan queue:retry <id>` for job diagnostics. Provider errors are saved on the insight row and also re-thrown to queue failure handling.
