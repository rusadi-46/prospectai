# Phase 2 delivery slices

## 2A — Crawl intelligence foundation (included)

- Technology fingerprints embedded into crawl page records.
- Aggregated technology profile.
- Rules-based audit and evidence-linked service recommendations.
- Queue orchestration and Intelligence page.

## 2B — Competitor benchmarking (schema foundation only in this package)

- Competitor registration and public-URL validation.
- Competitor crawl runs and normalized page signals.
- Side-by-side SEO/content/technology comparison.
- Change history and recurring snapshot jobs.

## 2C — Browser performance and AI synthesis (partially scaffolded)

- Optional Lighthouse CLI job is included but disabled by default.
- Add isolated browser worker, private-IP/redirect egress controls, and retention policy before enabling in production.
- Connect structured findings to existing `BusinessAnalysisManager` for AI-written opportunity summaries; persist model, provider, confidence, evidence references, and prompt version.
- Add provider fallback, timeout, token budget, retry, and cost telemetry.

## 2D — Production hardening

- Harden crawler against DNS rebinding, redirect-to-private targets, IPv6/mapped IP edge cases, nonstandard ports, oversized/slow responses, and decompression bombs.
- Add domain-level rate limits, robots/terms policy, crawl budgets, job idempotency, and retry backoff.
- Add audit logs, retention/deletion controls, authorization policies, and tenant isolation tests.
- Add observability for crawl success, page coverage, audit duration, queue lag, AI cost, and failure rate.

## Phase 2 acceptance gates

- A crawl creates a completed `crawl_run` and page-level signals.
- Audit runs before recommendations, never concurrently in the chain.
- Re-running a crawl updates the technology profile and creates a new audit run.
- Recommendations show evidence and remain suggestions requiring human review.
- `/intelligence` only shows records in the selected workspace key.
- Lighthouse remains off unless a local binary and isolated runtime are configured.
- Email send remains behind existing approval and suppression checks.
