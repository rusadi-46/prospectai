<?php

namespace App\Domain\WhatsApp\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\CompanyProfile;
use App\Domain\Proposals\Services\ProposalTemplateBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Teks pendekatan marketing via WhatsApp. Setiap placeholder hanya diisi dari data yang tersimpan;
 * bila datanya kosong, lead tersebut tidak dikirimi (tidak ada kalimat bolong atau karangan).
 */
class WaTemplates
{
    public const DEFAULT = 'perkenalan';

    public const MAX_LENGTH = 1000;

    public const PLACEHOLDERS = [
        'nama' => 'Nama bisnis lead',
        'kota' => 'Kota lead',
        'kategori' => 'Kategori bisnis',
        'website' => 'Alamat website lead',
        'temuan' => 'Dua temuan utama dari audit website',
        'link_proposal' => 'Tautan proposal online yang sudah dibagikan',
        'pengirim' => 'Nama Anda (akun yang login)',
        'perusahaan' => 'Nama perusahaan (diisi di Integrasi)',
    ];

    private const BUILT_IN = [
        'perkenalan' => ['label' => 'Perkenalan ramah', 'text' => "Halo Kak, salam kenal! 👋\nSaya {pengirim} dari {perusahaan}. Kami membantu bisnis supaya lebih mudah ditemukan dan dihubungi calon pelanggan lewat internet.\n\nSaya melihat {nama} dan terpikir mungkin ada yang bisa kami bantu. Boleh saya kirimkan gambaran singkatnya?\n\nKalau belum berkenan, balas STOP saja ya, Kak. Terima kasih 🙏"],
        'tanpa_website' => ['label' => 'Belum punya website', 'text' => "Halo Kak, salam kenal! 👋\nSaya {pengirim} dari {perusahaan}. Saya melihat {nama}, tetapi belum menemukan website resminya.\n\nWebsite sederhana bisa membantu calon pelanggan mengenal layanan Kakak dan menghubungi lebih cepat. Boleh saya kirimkan gambaran singkatnya? Gratis, tanpa kewajiban.\n\nKalau belum berkenan, balas STOP saja ya. Terima kasih 🙏"],
        'audit' => ['label' => 'Hasil cek website', 'text' => "Halo Kak, salam kenal! 👋\nSaya {pengirim} dari {perusahaan}. Saya sempat mengecek website {website} dan menemukan beberapa hal yang bisa ditingkatkan, misalnya {temuan}.\n\nBoleh saya kirimkan ringkasan hasil pemeriksaannya? Gratis, tanpa kewajiban.\n\nKalau belum berkenan, balas STOP saja ya. Terima kasih 🙏"],
        'proposal' => ['label' => 'Kirim tautan proposal', 'text' => "Halo Kak, saya {pengirim} dari {perusahaan} 👋\nKami sudah menyiapkan penawaran singkat untuk {nama}. Silakan dibaca santai di sini:\n{link_proposal}\n\nKalau ada yang ingin ditanyakan atau disesuaikan, balas chat ini saja ya. Kalau tidak berkenan dihubungi lagi, balas STOP. Terima kasih 🙏"],
        'follow_up' => ['label' => 'Follow-up santai', 'text' => "Halo Kak, saya {pengirim} dari {perusahaan} 👋\nMau menyapa lagi soal pesan saya sebelumnya untuk {nama}. Barangkali belum sempat terbaca karena sedang sibuk.\n\nKalau berkenan, saya bisa jelaskan singkat lewat chat, kapan saja Kakak longgar. Kalau belum perlu, balas STOP saja ya. Terima kasih 🙏"],
    ];

    /** @var array<string,?string> */
    private array $companyCache = [];

    public function __construct(private CompanyProfile $company, private ProposalTemplateBuilder $proposals) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::BUILT_IN);
    }

    public function label(string $key): string
    {
        return self::BUILT_IN[$key]['label'] ?? $key;
    }

    /** @return list<array{key:string,label:string,text:string,custom:bool}> */
    public function all(): array
    {
        $saved = DB::table('prospectai_settings')->where('key', 'like', 'wa.template.%')->pluck('value', 'key');

        return array_map(function (string $key) use ($saved) {
            $raw = $saved['wa.template.'.$key] ?? null;
            $custom = is_string($raw) ? (json_decode($raw, true)['value'] ?? null) : null;

            return ['key' => $key, 'label' => $this->label($key), 'text' => $custom ?: self::BUILT_IN[$key]['text'], 'custom' => (bool) $custom];
        }, $this->keys());
    }

    public function text(string $key): string
    {
        return collect($this->all())->firstWhere('key', $key)['text'] ?? self::BUILT_IN[self::DEFAULT]['text'];
    }

    public function save(string $key, string $text): void
    {
        DB::table('prospectai_settings')->updateOrInsert(
            ['key' => 'wa.template.'.$key],
            ['value' => json_encode(['value' => $text], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function reset(string $key): void
    {
        DB::table('prospectai_settings')->where('key', 'wa.template.'.$key)->delete();
    }

    /** @return list<string> placeholder yang tidak dikenal (salah ketik akan terkirim apa adanya bila tidak ditolak) */
    public function unknownPlaceholders(string $text): array
    {
        preg_match_all('/\{([^{}\s]*)\}/', $text, $m);

        return array_values(array_unique(array_diff($m[1], array_keys(self::PLACEHOLDERS))));
    }

    /** @return array{message:string,missing:list<string>} missing = placeholder yang datanya kosong untuk lead ini */
    public function render(string $text, Lead $lead, string $senderName): array
    {
        $values = [];
        $missing = [];
        foreach (array_keys(self::PLACEHOLDERS) as $name) {
            if (! str_contains($text, '{'.$name.'}')) {
                continue;
            }
            $value = trim((string) $this->value($name, $lead, $senderName));
            if ($value === '') {
                $missing[] = $name;

                continue;
            }
            $values['{'.$name.'}'] = $value;
        }

        return ['message' => strtr($text, $values), 'missing' => $missing];
    }

    private function value(string $name, Lead $lead, string $senderName): ?string
    {
        return match ($name) {
            'nama' => $lead->business_name,
            'kota' => $lead->city,
            'kategori' => str_replace('_', ' ', (string) $lead->category),
            'website' => rtrim((string) preg_replace('~^https?://~i', '', (string) $lead->website_url), '/'),
            'temuan' => $this->findings($lead),
            'link_proposal' => Proposal::where('lead_id', $lead->id)->whereNotNull('share_token')->latest('id')->first()?->shareUrl(),
            'pengirim' => $senderName,
            'perusahaan' => $this->companyCache['name'] ??= $this->company->get()['name'],
            default => null,
        };
    }

    /** Dua masalah utama dengan kalimat yang sama seperti di proposal; kosong bila website belum diaudit. */
    private function findings(Lead $lead): ?string
    {
        if (! $lead->website_url || ! $lead->audits()->exists()) {
            return null;
        }
        $problems = $this->proposals->build($lead, 'id')['content']['problems'] ?? [];

        return implode(' dan ', array_map(fn ($p) => mb_strtolower($p['title']), array_slice($problems, 0, 2)));
    }
}
