# Arsip

Fitur yang tidak dipakai dalam alur cari klien → audit → proposal, dipindahkan ke sini pada 5 November 2026.
Struktur folder sama dengan aslinya. Folder ini tidak dimuat aplikasi (bukan bagian autoload `app/`, rute, tes, atau build).
Alasan per fitur: `docs/ALUR-DAN-PERUBAHAN.md`.

| Isi | Fitur |
|---|---|
| `routes/phase2…phase9.php` | File rute per fase lama (yang masih dipakai sudah digabung ke `routes/prospectai.php`) |
| `app/Http/Controllers/Frontend`, `Workflow`, `Governance`, `Humanize`, `Intelligence`, `CrmController`, `IntelligenceController` | Menu Otomasi & AI, halaman CRM dan Intelligence |
| `app/Domain/Workflow`, `Governance`, `Guardrails`, `Humanize` | Workflow runner, izin, AI skills, guardrail, humanize |
| `app/Console/Commands/ProspectAiGrantPermissions.php` | Izin `workflow.*` |
| `app/Http/Controllers/SalesProposalController.php` | Versi lengkap dengan Proposal Builder (create/store) |
| `config/prospectai-skills.php`, `config/prospectai-phase6.php` | Konfigurasi skill AI |
| `resources/js/...` | Halaman dan layout terkait |
| `tests/...` | Tes fitur di atas |

## Memulihkan satu fitur

1. Pindahkan file kembali ke path yang sama (hapus awalan `_archive/`).
2. Daftarkan rutenya lagi di `routes/prospectai.php` (salin dari file `phase*.php` di sini).
3. Untuk Workflows: pulihkan juga `PermissionGate`, perintah grant-permissions, dan prop `can.automation` di `HandleInertiaRequests`.
4. `php artisan wayfinder:generate --with-form && npm run build`.

Tabel database fitur ini tidak dihapus, jadi data lama masih ada.
