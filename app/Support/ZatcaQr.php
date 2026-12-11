<?php

namespace App\Support;

/**
 * رمز QR للفاتورة الإلكترونية (المرحلة الأولى - هيئة الزكاة والضريبة والجمارك):
 * TLV مشفّر Base64 يحتوي: اسم البائع، الرقم الضريبي، وقت الفاتورة، الإجمالي مع الضريبة، مبلغ الضريبة.
 */
class ZatcaQr
{
    public static function make(string $seller, string $vatNumber, string $isoTime, string $total, string $vat): string
    {
        $tlv = '';
        foreach ([1 => $seller, 2 => $vatNumber, 3 => $isoTime, 4 => $total, 5 => $vat] as $tag => $value) {
            $tlv .= chr($tag).chr(strlen($value)).$value;
        }

        return base64_encode($tlv);
    }

    /** فك الترميز — مفيد للاختبار. */
    public static function decode(string $b64): array
    {
        $bin = base64_decode($b64);
        $out = [];
        $i = 0;
        while ($i < strlen($bin)) {
            $tag = ord($bin[$i]);
            $len = ord($bin[$i + 1]);
            $out[$tag] = substr($bin, $i + 2, $len);
            $i += 2 + $len;
        }

        return $out;
    }
}
