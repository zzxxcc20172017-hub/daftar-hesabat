<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** ترقيم تسلسلي مستقل لكل شركة ولكل نوع مستند. */
class Numbering
{
    public const PREFIXES = [
        'invoice' => 'INV-',
        'quote' => 'QT-',
        'credit_note' => 'CN-',
        'purchase' => 'PUR-',
        'order' => 'PO-',
        'return' => 'PR-',
        'payment_in' => 'RCV-',
        'payment_out' => 'PAY-',
        'expense' => 'EXP-',
        'journal' => 'JV-',
        'customer' => 'C-',
        'supplier' => 'S-',
        'employee' => 'E-',
        'product' => 'P-',
    ];

    public static function next(string $key, ?int $companyId = null): string
    {
        $companyId ??= app(Tenant::class)->id();

        $n = DB::transaction(function () use ($key, $companyId) {
            $row = DB::table('sequences')->where('company_id', $companyId)->where('key', $key)->lockForUpdate()->first();
            if (! $row) {
                DB::table('sequences')->insert(['company_id' => $companyId, 'key' => $key, 'next' => 2]);

                return 1;
            }
            DB::table('sequences')->where('id', $row->id)->update(['next' => $row->next + 1]);

            return $row->next;
        });

        return (self::PREFIXES[$key] ?? strtoupper($key).'-').str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }
}
