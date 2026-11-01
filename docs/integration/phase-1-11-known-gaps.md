# Known gaps (after internal-mode integration)

NOT verified at runtime: Composer was unreachable in the build session, so no `vendor/`, no `php artisan`, no migrations, no PHPUnit, no `npm run build`.

## Must verify on first run

1. `php artisan migrate` on a fresh PostgreSQL DB; `php artisan route:list` (check the `where('skill', …)` constraint on `ai.skills.run`).
2. `php artisan test` — Phase 11 tests, Phase 10 contract test (`tests/Feature/ProspectAiIntegrationContractTest.php`), and `PublicUrlGuardTest`.
3. `npm run types:check && npm run build` after `php artisan wayfinder:generate` (needs vendor/).
4. Phase 9 relative imports (`../../lib`, `../../layouts`, `../../components`) resolve from `pages/ProspectAI/` by file presence; confirm with the TypeScript build.

## Open items

- **Authorization:** MVP controllers rely on `auth` only (acceptable for a trusted internal team). Any logged-in user can approve/send. Phase 8 permissions apply only to workflow, prompts, budget.
- **Unsigned unsubscribe:** opt-out is by reply keyword (Phase 4). No signed unsubscribe link.
- **Webhook:** HMAC + idempotency, no timestamp tolerance.
- **AI usage / budget:** usage recorded only by Humanize; budget enforced only in workflows. Five separate AI clients, no single provider layer.
- **AI output:** key-presence check, not full schema validation; evidence IDs not checked for relevance.
- **Workflow continuation** runs synchronously inside the approval request; a user can approve their own run.
- **DNS pinning** works with the cURL handler only; keep network egress rules as the second layer. Redirect targets are re-validated per hop.
- **Missing vs. product vision:** GEO intelligence, SEO keyword/Search Console, uptime/SSL/CWV monitoring, competitor keyword/content gap, billing, multi-workspace.
- **Dependencies:** `composer.json` untouched. README of MVP mentions `laravel/horizon` (optional) and dompdf (not used by any code).
- Test coverage still absent for: webhook signature/replay, duplicate-send under concurrency, budget enforcement, prompt injection.

## Ditambahkan putaran UI/alur

- Frontend dibangun & diperiksa visual (mobile 390, tablet 820, desktop 1440; terang & gelap) memakai harness lokal dengan data contoh dan stub wayfinder; BUKAN build Laravel sungguhan. Jalankan `npm run build` di mesin Anda.
- Halaman Sales/_, Campaigns/_, Intelligence/*, dan Phase 9 (Workflows, Approvals, Governance, Prompts) belum didesain ulang; hanya shell gandanya dihapus dan warnanya diselaraskan ke tema. Belum dicek per ukuran layar.
- Tombol 'Audit pending' menjadwalkan maks 50 crawl per klik.
