<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Proposals\Services\ProposalAiWriter;
use PHPUnit\Framework\TestCase;

class ProposalAiWriterTest extends TestCase
{
    public function test_solutions_outside_the_offered_services_are_dropped(): void
    {
        $out = ProposalAiWriter::clean([
            'title' => '  Penawaran   untuk Toko A ',
            'problems' => [
                ['title' => 'Website lambat', 'explanation' => 'Halaman butuh waktu lama.', 'impact' => 'Pengunjung pergi.'],
                ['title' => '', 'explanation' => 'tanpa judul dibuang'],
                'bukan objek',
            ],
            'solutions' => [
                ['service_key' => 'seo_optimization', 'title' => 'Perbaiki SEO', 'explanation' => 'x', 'result' => 'Lebih mudah ditemukan.'],
                ['service_key' => 'crypto_mining', 'title' => 'Layanan karangan', 'explanation' => 'y'],
            ],
            'next_steps' => ['Telepon singkat', '', 'Kirim akses'],
            'closing' => 'Terima kasih.',
        ], ['seo_optimization']);

        $this->assertSame('Penawaran untuk Toko A', $out['title']);
        $this->assertCount(1, $out['problems']);
        $this->assertSame(['seo_optimization'], array_column($out['solutions'], 'service_key'));
        $this->assertSame(['Telepon singkat', 'Kirim akses'], $out['next_steps']);
        $this->assertSame('', $out['opening']);   // missing fields fall back later, never crash
    }

    public function test_lists_and_text_are_bounded(): void
    {
        $many = array_fill(0, 12, ['title' => 'T', 'explanation' => str_repeat('a', 5000), 'impact' => 'i', 'severity' => 'urgent']);
        $out = ProposalAiWriter::clean(['problems' => $many, 'background' => str_repeat('b', 9000)], []);

        $this->assertCount(8, $out['problems']);
        $this->assertSame('medium', $out['problems'][0]['severity']);   // unknown level falls back to medium
        $this->assertSame(700, mb_strlen($out['problems'][0]['explanation']));
        $this->assertSame(2000, mb_strlen($out['background']));
    }
}
