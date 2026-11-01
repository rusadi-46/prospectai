# ProspectAI Phase 1–11 — Implementation Status

Legenda status:

- **ZIP-only**: kode ada di paket, belum terpasang di repository mana pun (belum ada target repo).
- **Partial**: ada di paket, tetapi cakupannya tidak lengkap menurut prompt.
- **Conflict**: butuh rekonsiliasi sebelum dipasang.
- **Missing**: tidak ada di paket.
- **Unverifiable**: butuh runtime/credential yang belum tersedia.

Catatan: karena tidak ada repository, **tidak ada item yang berstatus "sudah ada dan terverifikasi di repository"**.

## Per phase

| Phase                 | Status             | Bukti                                           | Gap utama                                                                                           |
| --------------------- | ------------------ | ----------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| 1 Starter             | ZIP-only           | `bootstrap.sh` membuat project Laravel + folder | Berhenti sebelum memasang starter React. Tidak diperlukan jika repo sudah ada                       |
| 1b MVP                | ZIP-only, Conflict | 57 file, lint lulus                             | `routes/web.php` menimpa starter; controller tanpa workspace scope/authorization; sender tanpa lock |
| 2 Intelligence        | ZIP-only           | 26 file                                         | Lighthouse butuh binary/Node runtime: Unverifiable                                                  |
| 2B Competitor         | ZIP-only           | 22 file                                         | AI insight: Unverifiable tanpa provider; bukan data real-time                                       |
| 3 Sales               | ZIP-only           | 24 file                                         | Proposal PDF hanya print view (dompdf disebut di README MVP tapi tidak dipakai)                     |
| 4 Automation          | ZIP-only           | 22 file, sender dengan lock                     | Tidak ada unsubscribe link bertanda tangan; follow-up manual (sesuai prompt)                        |
| 5 Copilot             | ZIP-only, Conflict | diperbaiki di Phase 10                          | `Pages/Campaigns/AnalyticsPanel.tsx` salah lokasi; webhook tanpa timestamp                          |
| 6 Guardrails          | ZIP-only, Partial  | Allowlist skill, anti-slop                      | Validasi output = cek key, bukan schema; evidence ID tidak divalidasi relevansinya                  |
| 7 Governance          | ZIP-only, Partial  | `ai_usage_events`                               | Usage hanya dicatat dari Humanize                                                                   |
| 8 Workflow/Permission | ZIP-only, Partial  | Default-deny, lock approval                     | Installer gagal (cek path salah); permission tidak mencakup fitur Phase 1–7; tanpa pemisahan tugas  |
| 9 Frontend            | ZIP-only, Conflict | 6 halaman                                       | Path `Pages/` huruf besar; installer gagal; digantikan Phase 10                                     |
| 10 Hardening          | ZIP-only           | 23 file perbaikan + contract test               | Klaim perbaikan cocok dengan diff statis; runtime belum terbukti                                    |
| 11 Tests              | ZIP-only, Partial  | ≈34 test method                                 | Tidak mencakup tenant/IDOR, SSRF lanjutan, webhook, duplicate send, budget                          |

## Per domain target produk

| Domain                                                    | Status                                                                                    |
| --------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Prospect Intelligence (discovery, enrichment, scoring)    | ZIP-only. Google Places: Unverifiable tanpa API key                                       |
| SEO Intelligence                                          | Partial: audit teknis dasar saja. Search Console/SERP: **Missing**                        |
| GEO Intelligence (AI answer engine visibility)            | **Missing**                                                                               |
| Website Intelligence                                      | Partial: crawl, audit, tech detection, Lighthouse. Uptime/SSL/CWV monitoring: **Missing** |
| Competitor Intelligence                                   | ZIP-only (snapshot + benchmark). Keyword/content gap: **Missing**                         |
| AI Growth Advisor                                         | Partial: rekomendasi + workflow approval                                                  |
| SaaS (workspace, membership, quota, billing, white-label) | **Missing**. Hanya `workspace_key` string + budget per workspace                          |

## Area keamanan

| Area                         | Status                                                                                      |
| ---------------------------- | ------------------------------------------------------------------------------------------- |
| Authorization server-side    | Partial (hanya Phase 8–9)                                                                   |
| Tenant isolation             | Missing (efektif single-tenant)                                                             |
| SSRF crawler                 | Partial, ada celah terverifikasi (CGNAT, IPv4-mapped IPv6, NAT64, multicast, DNS rebinding) |
| Webhook                      | Partial (HMAC + idempotency, tanpa timestamp)                                               |
| Email approval + suppression | Ada di dua sender; sender MVP tanpa proteksi kirim ganda                                    |
| AI usage + budget            | Partial (satu jalur saja)                                                                   |
| Secret di source             | Tidak ditemukan secret nyata di paket (hanya `.env.*.example`)                              |
