# Phase 2B Technical Specification

## Purpose

Add evidence-based competitor benchmarking and contextual AI analysis to Phase 2A. The feature is designed for a hybrid single-workspace-first product; every competitor and insight record is scoped by `workspace_key` and the parent lead.

## Domain flow

1. An authenticated user opens `/leads/{lead}/competitors`.
2. User adds competitor name and public website URL.
3. Controller validates input, rejects same-domain and duplicate entries, and binds competitor to the lead workspace.
4. User queues a benchmark. `BenchmarkLeadCompetitorsJob` processes active competitor sites sequentially.
5. `CompetitorSnapshotService` validates the destination, fetches only HTML homepage, follows a small number of manually validated redirects, extracts SEO/content/technology evidence, computes a heuristic score, and stores immutable snapshot history.
6. `GenerateCompetitorInsightJob` builds a comparison using the target lead's latest completed crawl and competitor snapshots.
7. `ContextualCompetitorAiService` sends supplied evidence to the configured Claude/OpenAI/OpenCode provider and stores structured JSON output.
8. UI displays benchmark evidence, AI summary, recommendations, provider, status, and confidence.

## Data model

- `competitor_sites`: existing Phase 2A table, extended with `last_scanned_at`, `last_error`.
- `competitor_snapshots`: existing Phase 2A table, extended with `status`, `error_message`, `page_count`, `content_hash`. `signals` and `technology_signals` hold extracted evidence.
- `competitor_ai_insights`: one row per benchmark/AI run; stores workspace, provider, benchmark payload, AI JSON, recommendations, confidence, status, errors, completion time.

## AI contract

JSON keys expected: `executive_summary`, `competitive_advantages`, `gaps`, `opportunities`, `recommended_services`, `prioritized_actions`, `confidence`, `missing_information`. Output is advisory. Never turn a hypothesis into a client-facing factual claim without human validation.

## Queue

Use Redis and a dedicated `intelligence` queue. Suggested worker:

```bash
php artisan queue:work redis --queue=crawling,auditing,intelligence,default --tries=2 --timeout=360
```

## Multi-tenant safeguards

Controllers compare the lead workspace with the authenticated user's `current_workspace_key` (fallback `internal`), then scope competitor mutation to that lead and workspace. For future SaaS, replace this transitional string key with organization/workspace foreign keys and enforce policies at the model/query layer. Add composite tenant indexes and PostgreSQL row-level security only after the tenancy model is finalized.

## Security limitations

Application DNS validation reduces SSRF risk but does not defeat all DNS rebinding/routing races. Production must enforce outbound firewall/egress policy and ideally pin resolved addresses at the transport layer. Only use for public, authorized websites. No port scanning, exploit testing, authentication bypass, or hidden content collection is performed.
