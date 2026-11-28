<?php

namespace App\Domain\Crawling\Services;

/**
 * How to reach a business, read from the links on its own pages: WhatsApp (wa.me / api.whatsapp.com), tel: numbers,
 * and social profiles. Small businesses in Indonesia answer WhatsApp far more often than e-mail, so this decides
 * whether a lead can be contacted at all.
 */
class ReachabilityExtractor
{
    private const SOCIAL = [
        'instagram' => '~^https?://(?:www\.)?instagram\.com/([A-Za-z0-9_.]{2,30})/?(?:[?#].*)?$~i',
        'facebook' => '~^https?://(?:www\.|m\.)?facebook\.com/([A-Za-z0-9.\-]{2,80})/?(?:[?#].*)?$~i',
        'tiktok' => '~^https?://(?:www\.)?tiktok\.com/@([A-Za-z0-9_.]{2,30})/?(?:[?#].*)?$~i',
        'linkedin' => '~^https?://(?:www\.)?linkedin\.com/(?:company|in)/([A-Za-z0-9\-_%]{2,100})/?(?:[?#].*)?$~i',
        'youtube' => '~^https?://(?:www\.)?youtube\.com/(@[A-Za-z0-9_.\-]{2,60}|channel/[A-Za-z0-9_\-]{10,40})/?(?:[?#].*)?$~i',
    ];

    /** Profile paths that are site features, not an account. */
    private const NOT_ACCOUNTS = ['sharer', 'share', 'sharer.php', 'p', 'reel', 'reels', 'explore', 'stories', 'tr', 'plugins', 'dialog', 'hashtag', 'intent'];

    /** @param iterable<string> $links @return array{whatsapp:?string,phone:?string,socials:array<string,string>} */
    public static function fromLinks(iterable $links): array
    {
        $wa = [];
        $tel = [];
        $socials = [];
        foreach ($links as $link) {
            $link = trim((string) $link);
            if (preg_match('~^https?://(?:wa\.me|api\.whatsapp\.com/send|(?:web\.)?whatsapp\.com/send)/?\??(?:phone=)?\+?(\d[\d\s\-]{7,16})~i', $link, $m)
                || preg_match('~^https?://wa\.me/\+?(\d{8,16})~i', $link, $m)) {
                if ($n = self::normalize($m[1])) {
                    $wa[$n] = ($wa[$n] ?? 0) + 1;
                }

                continue;
            }
            if (preg_match('~^tel:\s*([+\d][\d\s\-().]{6,20})~i', $link, $m)) {
                if ($n = self::normalize($m[1])) {
                    $tel[$n] = ($tel[$n] ?? 0) + 1;
                }

                continue;
            }
            foreach (self::SOCIAL as $network => $re) {
                if (! isset($socials[$network]) && preg_match($re, $link, $m) && ! in_array(strtolower(trim($m[1], '/')), self::NOT_ACCOUNTS, true)) {
                    $socials[$network] = strtok($link, '?#');
                }
            }
        }
        arsort($wa);
        arsort($tel);
        // Numeric string keys become integers in PHP arrays; numbers must stay strings (leading digits, JSON, UI).
        $topWa = array_key_first($wa);
        $topTel = array_key_first($tel);
        $topWa = $topWa === null ? null : (string) $topWa;
        $topTel = $topTel === null ? null : (string) $topTel;

        return [
            'whatsapp' => $topWa,
            // A WhatsApp number is the best phone too; otherwise the most linked tel: number.
            'phone' => $topWa ?? $topTel,
            'socials' => $socials,
        ];
    }

    /** Pure: digits in international form (Indonesian 08… becomes 628…), or null when it is not a plausible number. */
    public static function normalize(string $raw): ?string
    {
        $d = preg_replace('/\D/', '', $raw);
        if (str_starts_with($d, '0')) {
            $d = '62'.substr($d, 1);
        }

        return strlen($d) >= 9 && strlen($d) <= 15 ? $d : null;
    }
}
