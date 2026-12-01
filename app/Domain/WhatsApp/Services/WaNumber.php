<?php

namespace App\Domain\WhatsApp\Services;

use App\Domain\Leads\Models\Lead;

/** Menentukan nomor WhatsApp sebuah lead dalam format internasional tanpa "+". */
class WaNumber
{
    /** Nomor dari isian bebas: hanya seluler Indonesia (08…, 8…, 628…). Telepon rumah dianggap tidak punya WhatsApp. */
    public static function mobile(?string $raw): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $raw);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^628\d{7,12}$/', $digits) ? $digits : null;
    }

    /**
     * Urutan sumber: nomor yang diisi sendiri di form audit gratis, tautan WhatsApp di website, lalu telepon lead.
     * Dua sumber pertama sudah pasti WhatsApp, jadi nomor non-seluler atau luar negeri diterima.
     *
     * @return array{number:string,source:string}|null
     */
    public static function forLead(Lead $lead): ?array
    {
        $meta = $lead->source_metadata ?? [];
        foreach (['inbound' => $meta['inbound']['whatsapp'] ?? null, 'website' => $meta['reach']['whatsapp'] ?? null] as $source => $raw) {
            $digits = (string) preg_replace('/\D+/', '', (string) $raw);
            if (preg_match('/^[1-9]\d{8,14}$/', $digits)) {
                return ['number' => $digits, 'source' => $source];
            }
        }

        $mobile = self::mobile($lead->phone);

        return $mobile === null ? null : ['number' => $mobile, 'source' => 'phone'];
    }
}
