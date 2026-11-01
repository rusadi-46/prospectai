<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Campaigns\Services\ReplyClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReplyClassifierTest extends TestCase
{
    #[DataProvider('replyProvider')]
    public function test_it_classifies_common_replies(string $subject, string $body, string $expected): void
    {
        $this->assertSame($expected, app(ReplyClassifier::class)->classify($subject, $body));
    }

    public static function replyProvider(): array
    {
        return [
            'unsubscribe English' => ['Re: proposal', 'Please remove me from your list', 'unsubscribe'],
            'unsubscribe Indonesian' => ['', 'Tolong jangan hubungi saya lagi', 'unsubscribe'],
            'out of office' => ['', 'I am currently out of office', 'out_of_office'],
            'not interested English' => ['', 'We are not interested at this time', 'not_interested'],
            'not interested Indonesian' => ['', 'Saat ini kami tidak tertarik', 'not_interested'],
            'interested English' => ['', 'Let us discuss this next week', 'interested'],
            'interested Indonesian' => ['', 'Kami tertarik, boleh diskusi?', 'interested'],
            'question English' => ['', 'What is included in the package?', 'question'],
            'question Indonesian' => ['', 'Berapa biaya layanan ini?', 'question'],
            'unknown' => ['', 'Thank you for the update', 'unknown'],
        ];
    }

    public function test_unsubscribe_rule_has_precedence_over_interest_words(): void
    {
        $this->assertSame('unsubscribe', app(ReplyClassifier::class)->classify('', 'I am interested but please unsubscribe me'));
    }
}
