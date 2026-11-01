<?php

namespace App\Domain\Campaigns\Services;

class ReplyClassifier
{
    public function classify(string $subject, string $body): string
    {
        $text = mb_strtolower($subject.' '.$body);

        $rules = [
            'unsubscribe' => ['unsubscribe', 'remove me', 'stop emailing', 'do not contact', 'jangan hubungi', 'berhenti email'],
            'out_of_office' => ['out of office', 'away from the office', 'on leave', 'cuti sampai', 'sedang cuti'],
            'not_interested' => ['not interested', 'no thank you', 'not looking', 'tidak tertarik', 'belum membutuhkan'],
            'interested' => ['interested', 'let us discuss', 'let’s discuss', 'schedule a call', 'please send', 'tertarik', 'boleh diskusi', 'minta penawaran'],
            'question' => ['how much', 'what is included', 'can you explain', 'berapa biaya', 'apa saja yang termasuk'],
        ];

        foreach ($rules as $label => $phrases) {
            foreach ($phrases as $phrase) {
                if (str_contains($text, mb_strtolower($phrase))) {
                    return $label;
                }
            }
        }

        return 'unknown';
    }
}
