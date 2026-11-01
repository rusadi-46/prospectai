# ProspectAI Phase 1–11 — File Conflict Matrix

Path target dinormalisasi (prefix `overlay/` Phase 10/11 dihapus). README, manifest, `docs/`, `scripts/`, dan `.env.*.example` tidak dihitung. Diff dihitung dengan `diff -u` antar versi berurutan.

## 1. File yang ditulis oleh lebih dari satu paket (31 pasangan, 29 path)

| Target path                                                        | Versi lama → baru | Diff                | Kanonis yang diusulkan         | Catatan                                                                                   |
| ------------------------------------------------------------------ | ----------------- | ------------------- | ------------------------------ | ----------------------------------------------------------------------------------------- |
| app/Domain/Crawling/Services/SafeWebsiteCrawler.php                | 01b → 02 → 02b    | +46/-0, +7/-1       | 02b (lalu hardening SSRF baru) | Superset bertahap. Tetap punya celah SSRF (lihat audit §5.11)                             |
| app/Domain/Crawling/Jobs/CrawlLeadJob.php                          | 01b → 02          | +22/-8              | 02                             | Memicu intelligence pipeline                                                              |
| app/Domain/Crawling/Models/CrawlPage.php                           | 01b → 02          | +9/-3               | 02                             | Tambah `technology_signals`                                                               |
| app/Domain/Intelligence/Models/CompetitorSite.php                  | 02 → 02b          | +2/-0               | 02b                            |                                                                                           |
| app/Domain/Intelligence/Models/CompetitorSnapshot.php              | 02 → 02b          | +4/-1               | 02b                            |                                                                                           |
| resources/js/pages/Intelligence/Index.tsx                          | 02 → 02b          | +4/-1               | 02b                            | Link ke halaman competitor                                                                |
| app/Domain/Proposals/Models/Proposal.php                           | 01b → 03          | +27/-4              | 03                             | Kolom pricing/status baru                                                                 |
| app/Domain/Outreach/Models/OutreachMessage.php                     | 01b → 04          | +16/-2              | 04                             | Relasi campaign                                                                           |
| app/Domain/Sales/Services/SalesWorkspace.php                       | 03 → 10           | +5/-1               | 10                             | Fallback ke `request()`. Masih membaca kolom `users.current_workspace_key` yang tidak ada |
| app/Domain/Copilot/Services/EmailCopyGenerator.php                 | 05 → 10           | +3/-3               | 10                             | Perbaikan namespace                                                                       |
| app/Http/Controllers/Copilot/CampaignCopilotController.php         | 05 → 10           | +2/-2               | 10                             | Perbaikan namespace                                                                       |
| app/Http/Controllers/Webhooks/InboundReplyWebhookController.php    | 05 → 10           | +53/-23             | 10                             | Perbaikan schema (`recipient_email`, `recipient_id`)                                      |
| app/Http/Controllers/Intelligence/AiSkillController.php            | 06 → 10           | +1/-1               | 10                             | Namespace `SalesWorkspace`                                                                |
| app/Http/Controllers/Intelligence/LeadIntelligenceController.php   | 06 → 10           | +1/-1               | 10                             | idem                                                                                      |
| app/Http/Controllers/Governance/GovernanceController.php           | 07 → 10           | +1/-1               | 10                             | idem                                                                                      |
| app/Http/Controllers/Humanize/HumanizeController.php               | 07 → 10           | +1/-1               | 10                             | idem                                                                                      |
| app/Domain/Workflow/Services/WorkflowRunner.php                    | 08 → 10           | +182/-76            | 10                             | Rewrite: AI call di luar transaksi, continuation per step                                 |
| app/Http/Controllers/Workflow/WorkflowApprovalController.php       | 08 → 10           | +25/-4              | 10                             | Continuation setelah commit                                                               |
| app/Http/Controllers/Workflow/WorkflowController.php               | 08 → 10           | +1/-1               | 10                             | Namespace                                                                                 |
| app/Http/Controllers/Workflow/PromptVersionController.php          | 08 → 10           | +1/-1               | 10                             | Namespace                                                                                 |
| app/Http/Controllers/Workflow/WorkspaceBudgetController.php        | 08 → 10           | +1/-1               | 10                             | Namespace                                                                                 |
| app/Http/Controllers/Frontend/Prospect*PageController.php (6 file) | 09 → 10           | +1/-1 masing-masing | 10                             | Namespace                                                                                 |
| resources/js/components/prospectai/page-heading.tsx                | 09 → 10           | identik             | salah satu                     |                                                                                           |
| resources/js/layouts/prospectai-layout.tsx                         | 09 → 10           | identik             | salah satu                     |                                                                                           |
| routes/phase9.php                                                  | 09 → 10           | identik             | salah satu                     |                                                                                           |

Kesimpulan: untuk semua pasangan di atas, versi yang lebih baru adalah superset atau perbaikan dari versi sebelumnya. Aturan "phase terbaru menang" aman untuk file ini, **dengan syarat** perbaikan lanjutan (SSRF, tenant) dibuat sebagai perubahan baru, bukan dengan menimpa lagi.

## 2. Konflik huruf besar/kecil (case collision)

| Path A                                                                                            | Path B                                                       | Sumber         | Keputusan yang diusulkan                                                   |
| ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ | -------------- | -------------------------------------------------------------------------- |
| resources/js/Pages/ProspectAI/{Dashboard,Approvals,Governance,Prompts,Intelligence,Workflows}.tsx | resources/js/pages/ProspectAI/…                              | 09 vs 10       | Pakai **hanya** `pages/` (10). Jangan salin `Pages/` dari Phase 9          |
| resources/js/Pages/Campaigns/AnalyticsPanel.tsx                                                   | resources/js/pages/Campaigns/                                | 05 vs 04       | Pindahkan ke `pages/Campaigns/` atau `components/` (bukan halaman Inertia) |
| resources/js/pages/Dashboard.tsx, pages/Settings/Index.tsx (MVP)                                  | pages/dashboard.tsx, pages/settings/* (starter, perlu dicek) | 01b vs starter | Ganti nama halaman MVP (mis. `ProspectAI/Home`, `ProspectAI/Settings`)     |

## 3. File yang bertabrakan dengan starter kit

| File                           | Risiko                                                                            | Keputusan yang diusulkan                                                                              |
| ------------------------------ | --------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| routes/web.php (MVP, 30 baris) | Menimpa web.php starter. Route auth/settings dan route `dashboard` starter hilang | Merge manual: pertahankan isi starter, pindahkan route MVP ke `routes/prospectai.php`, lalu `require` |
| routes/api.php (MVP)           | Laravel 11+ tidak memuat api.php tanpa `php artisan install:api` (Sanctum)        | Putuskan: aktifkan Sanctum atau hapus endpoint `/api/v1/leads`                                        |
| tests/Feature/* (MVP, 02–04)   | Bisa tumpang tindih dengan test bawaan starter                                    | Cek nama saat merge                                                                                   |

## 4. Route: tumpang tindih nama/URL

Tidak ada nama route yang duplikat antar paket. URL berdekatan tapi tidak bentrok: `/intelligence` (02) vs `/intelligence/leads` (06); `/proposals/{id}` (01b) vs `/sales/proposals/{id}` (03). Route Phase 8 tidak bernama (frontend Phase 9 memanggil URL langsung). Route Phase 9 memakai prefix `/app`.

Cara registrasi installer berbeda-beda (`require` vs `require_once`). Phase 3/4 mengecek string `routes/phase3.php` tetapi menulis `__DIR__.'/phase3.php'`, sehingga cek idempotensinya tidak pernah cocok. Aman karena `require_once`, tetapi baris akan dobel jika installer diulang.

## 5. Migration: urutan dan ketergantungan

| Migration               | Tabel/kolom                                                                              | Bergantung pada   |
| ----------------------- | ---------------------------------------------------------------------------------------- | ----------------- |
| 2026_10_30_000001 (01b) | 13 tabel inti                                                                            | `users` (starter) |
| 2026_10_31_000001 (02)  | `leads.workspace_key`, tech profile, lighthouse, opportunity, competitor_sites/snapshots | 01b               |
| 2026_10_31_000002 (2b)  | kolom competitor, `competitor_ai_insights`                                               | 02                |
| 2026_11_01_000001 (03)  | service_catalog, sales_deals, sales_tasks, kolom proposals                               | 01b               |
| 2026_11_02_000001 (04)  | campaigns/steps/recipients/replies, kolom outreach                                       | 01b, 03 (urutan)  |
| 2026_11_03_000001 (05)  | kolom AI di replies                                                                      | 04                |
| 2026_11_04_000001 (06)  | lead_intelligence_scores, ai_guardrail_events                                            | 01b               |
| 2026_11_05_000001 (07)  | ai_usage_events                                                                          | users             |
| 2026_11_06_000001 (08)  | 9 tabel workflow/permission/prompt/budget + seed 7 permission                            | users             |

Urutan timestamp sudah sesuai dependency. Phase 2/2B/3/4/5/6/7 memakai guard `hasTable/hasColumn` (idempoten). Migration 01b dan 08 tidak memakai guard. Migration 08 melakukan seed data di dalam `up()`. Belum ada migration yang menambah `users.current_workspace_key`.
