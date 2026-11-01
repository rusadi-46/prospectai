# ProspectAI Phase 1–11 — Repository Audit (Batch 1, read-only)

Tanggal audit: 2026-10-31
Mode: inspeksi saja. Tidak ada source code yang diubah, tidak ada installer yang dijalankan, tidak ada database yang disentuh.

## 1. Input yang tersedia

| Input                                              | Status         | Bukti                                                                                                                                 |
| -------------------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Bundle `prospectai-complete-phases-1-to-11.zip`    | Tersedia       | SHA-256 `bd6a3a6f…6117`                                                                                                               |
| 13 paket ZIP di `packages/`                        | Tersedia, utuh | SHA-256 cocok dengan `MANIFEST.json` (13/13), CRC lulus (13/13), jumlah entri cocok (13/13), tidak ada path traversal / absolute path |
| **Repository aplikasi Laravel (target integrasi)** | **TIDAK ADA**  | Hanya prompt dan bundle yang diunggah. Bundle sendiri menyatakan MVP adalah _overlay_, bukan instalasi Laravel lengkap                |

Konsekuensi: `git status`, `composer.json`, `package.json`, konfigurasi Inertia, `.env`, dan CI **tidak dapat diaudit**. Semua temuan di bawah berasal dari isi paket saja. Status integrasi saat ini: **BLOCKED** sampai target repository ditentukan (lihat §6).

## 2. Environment workspace audit

| Tool              | Versi                               |
| ----------------- | ----------------------------------- |
| PHP CLI           | 8.3.6                               |
| Composer          | tersedia (plugins disabled)         |
| Node / npm        | 22.23.4 / 10.9.9                    |
| PostgreSQL client | 16.15 (server belum diinisialisasi) |
| Redis server      | 7.0.15                              |

Cukup untuk membuat starter Laravel 13 + menjalankan test di database lokal sekali pakai pada Batch 2, bila disetujui.

## 3. Isi paket

| #   | Paket                             | File | Isi utama                                                                                                             |
| --- | --------------------------------- | ---- | --------------------------------------------------------------------------------------------------------------------- |
| 1   | 01-phase1-starter                 | 3    | `preflight.sh`, `bootstrap.sh` (membuat project Laravel + folder domain). Tidak ada kode aplikasi                     |
| 1b  | 01b-full-mvp-baseline             | 57   | Leads, crawler, audit, 4 adapter AI, proposal, outreach, CRM, 9 halaman React, 1 migration (13 tabel), 2 feature test |
| 2   | 02-intelligence                   | 26   | Technology detection, Lighthouse job, opportunity, crawler v2, `workspace_key` di `leads`                             |
| 2B  | 02b-competitor-intelligence       | 22   | Competitor site/snapshot/benchmark/AI insight, crawler v3                                                             |
| 3   | 03-sales-intelligence             | 24   | Deals, tasks, service catalog, pricing, forecast, proposal builder + print view, `SalesWorkspace`                     |
| 4   | 04-sales-automation               | 22   | Campaign, step, recipient, reply, approved sender (lock + idempotent), reply classifier                               |
| 5   | 05-ai-sales-copilot               | 15   | Copilot email, inbound webhook HMAC, analytics panel                                                                  |
| 6   | 06-lead-intelligence-guardrails   | 16   | Lead intelligence scorer, `AiSkillRunner`, anti-slop, skill allowlist                                                 |
| 7   | 07-ai-governance-humanize         | 14   | Humanize, `ai_usage_events`, governance/red-team endpoint                                                             |
| 8   | 08-workflow-permission-system     | 14   | Workflow, permission (default-deny), approval, prompt versions, budget                                                |
| 9   | 09-frontend-operational-dashboard | 20   | 6 halaman `ProspectAI/*`, layout, API client (di `Pages/` huruf besar)                                                |
| 10  | 10-production-hardening           | 34   | Overlay perbaikan untuk 23 file Phase 3/5–9 + contract test + `verify-phase10.sh`                                     |
| 11  | 11-comprehensive-test-suite       | 14   | 10 file test (≈34 test method) + `test-prospectai.sh`                                                                 |

Total kode: 172 file PHP, ≈9.900 baris PHP/TSX/TS/shell.

## 4. Pemeriksaan statis yang benar-benar dijalankan

| Pemeriksaan                                                     | Command                                | Hasil                                                                                                              |
| --------------------------------------------------------------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Checksum & CRC                                                  | Python `hashlib` + `zipfile.testzip()` | PASS 13/13                                                                                                         |
| PHP syntax                                                      | `php -l` pada 172 file                 | PASS 172/172                                                                                                       |
| Shell syntax                                                    | `bash -n` pada semua `*.sh`            | PASS                                                                                                               |
| Resolusi class `App\…` (set file final, "phase terbaru menang") | skrip referensi `use`/`::class`        | Hanya `App\Http\Controllers\Controller` yang tidak ada → disediakan starter kit. Tidak ada namespace salah tersisa |
| PSR-4 path vs namespace                                         | skrip yang sama                        | Tidak ada mismatch                                                                                                 |
| Filter IP crawler                                               | `filter_var(... NO_PRIV_RANGE          | NO_RES_RANGE)` dengan 15 alamat uji                                                                                | 7 alamat berbahaya **lolos** (lihat §5) |

Belum dijalankan (tidak ada target app): Laravel boot, `route:list`, migration, `php artisan test`, `npm run build`, typecheck.

## 5. Temuan utama

### Blocker / integrasi

1. **Tidak ada target repository.** Bundle butuh starter Laravel 13 React (TypeScript) yang sudah ada.
2. **`routes/web.php` MVP menimpa file starter secara utuh.** File MVP tidak berisi `require` untuk route auth/settings milik starter. Jika disalin begitu saja, route login/settings starter hilang. Harus di-_merge_ manual.
3. **Installer Phase 8 dan 9 pasti gagal.** Keduanya mengecek `app/Domain/Sales/Models/SalesWorkspace.php`, padahal Phase 3 hanya menyediakan `Services/SalesWorkspace.php`. Phase 10 README hanya menyebut Phase 9; installer Phase 8 juga terdampak.
4. **Konflik huruf besar/kecil path frontend.** Phase 5 dan 9 menaruh file di `resources/js/Pages/…`; Phase 10 menyalin ulang ke `resources/js/pages/…`. Hasilnya dua salinan halaman yang sama. Di macOS/Windows (filesystem case-insensitive) ini bentrok. MVP juga menambah `pages/Dashboard.tsx` dan `pages/Settings/Index.tsx`, yang kemungkinan bentrok dengan `pages/dashboard.tsx` dan `pages/settings/` milik starter (perlu dicek pada starter aktual).
5. **Installer mengubah `.env`.** Phase 2–7 menambahkan isi `.env.*.example` ke `.env`; Phase 5/6/7 melakukannya tanpa cek duplikat (dobel jika diulang). Ini bertentangan dengan aturan prompt "jangan ubah `.env` tanpa izin". Rekomendasi: jangan pakai installer; salin file secara terkontrol.

### Tenant isolation (sesuai dugaan prompt — belum lengkap)

6. **Tidak ada tabel `workspaces` atau membership.** Workspace hanya string `workspace_key` default `'internal'`.
7. **Kolom `users.current_workspace_key` dibaca tapi tidak pernah dibuat** oleh migration mana pun. Akibatnya semua user selalu jatuh ke `'internal'`: aplikasi ini secara efektif **single-tenant**.
8. **Controller MVP (Lead, Proposal, Outreach, CRM, Discovery, Dashboard, Settings) tidak memfilter workspace dan tidak punya authorization** selain `auth`. Setiap user login dapat melihat/mengubah semua lead, proposal, dan mengirim email yang sudah di-approve.
9. Tabel tanpa `workspace_key`: `lead_contacts`, `crawl_runs`, `crawl_pages`, `website_audits`, `audit_findings`, `opportunity_analyses`, `proposal_items`, `crm_activities`, `competitor_snapshots`, workflow steps/step runs. `email_suppressions.email` unik global.
10. Permission Phase 8 hanya mencakup workflow/prompt/budget. Fitur Phase 1–7 tidak memakai `PermissionGate`.

### Keamanan

11. **SSRF crawler (High).** Filter IP meloloskan `100.64.0.0/10` (termasuk `100.100.100.200`, metadata Alibaba Cloud), `198.18.0.0/15`, multicast `224.0.0.0/4`, IPv4-mapped IPv6 (`::ffff:127.0.0.1`, `::ffff:169.254.169.254`), dan NAT64 (`64:ff9b::/96`). Tidak ada DNS pinning (DNS dicek, lalu Guzzle me-resolve ulang → rentan DNS rebinding). `SafeWebsiteCrawler` memuat seluruh body sebelum cek ukuran dan tidak membatasi port. `CompetitorSnapshotService` lebih baik (streaming, port 80/443, batas redirect) tetapi celah filter IP dan DNS rebinding sama. Ada dua validator URL terpisah: perlu disatukan.
12. **Pengirim email MVP (`ApprovedEmailSender`) tanpa lock/idempotency.** Dua request `send` bersamaan dapat mengirim email ganda. Sender kampanye Phase 4 sudah benar (lock + status `sending`).
13. **Webhook inbound** sudah memakai HMAC-SHA256 + `hash_equals`, batas body, idempotency `provider_message_id` (unique), CSRF dikecualikan. Belum ada timestamp tolerance; replay hanya tertahan oleh idempotency.
14. **Workflow approval** sudah memakai lock + permission server-side. Belum ada pemisahan tugas (user yang menjalankan boleh meng-approve sendiri). Continuation masih synchronous di request HTTP.

### AI layer

15. **Empat jalur klien AI terpisah**: adapter MVP (Claude/OpenAI/OpenCode), `OpenAiCompatibleCopilot` (Phase 5), `AiSkillRunner` (Phase 6), `ContextualCompetitorAiService` (2B), plus `HumanizeDraftService`. `ProviderRegistry` (Phase 8) hanya mendaftarkan `openai-compatible`. Belum ada provider abstraction tunggal.
16. **Usage ledger dan budget tidak menyeluruh.** `AiUsageRecorder` hanya dipanggil dari Humanize; budget hanya dicek di `WorkflowRunner`. Panggilan AI dari MVP, copilot, skill runner, dan competitor insight tidak tercatat dan tidak dibatasi budget.
17. Validasi output AI berupa `json_decode` + cek key wajib, bukan validasi schema penuh.

### Test

18. Phase 11 berisi ≈34 test unit/kontrak. **Tidak ada test** untuk IDOR/cross-tenant, celah SSRF di atas, webhook signature/replay, duplicate send, budget, atau prompt injection.
19. `test-prospectai.sh` hanya menjalankan `tests/{Unit,Feature}/ProspectAI`. Test dari MVP/Phase 2–4 dan contract test Phase 10 (`tests/Feature/ProspectAiIntegrationContractTest.php`) tidak ikut. Exit code-nya benar (tidak memakai `|| true`).

## 6. Keputusan yang dibutuhkan sebelum Batch 2

1. **Target repository:** apakah sudah ada repo ProspectAI (GitHub/ZIP)? Jika tidak, setujui pembuatan starter Laravel 13 React (TypeScript) baru di workspace ini sebagai baseline.
2. **Model tenant:** tetap single-workspace (`internal`) untuk tahap ini dan tandai sebagai gap, atau bangun `workspaces` + membership + scoping sekarang (perubahan schema lintas phase).
3. **Suppression list:** global atau per workspace.
4. **Provider AI:** provider mana yang aktif, dan apakah semua jalur AI disatukan di belakang satu `ProviderRegistry` + usage ledger.
5. **Workflow continuation:** tetap synchronous (didokumentasikan) atau pindah ke queue job.
