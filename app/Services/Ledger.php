<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Support\Numbering;
use Illuminate\Validation\ValidationException;

/**
 * محرك القيد المزدوج: كل عملية في النظام تُترجم إلى قيد يومية متوازن.
 * السطور: [['account' => 'cash' | Account | id, 'debit' => x, 'credit' => y, 'memo' => '', 'cost_center_id' => null], ...]
 */
class Ledger
{
    public function post(string $date, string $description, ?string $sourceType, ?int $sourceId, array $lines, ?int $userId = null): JournalEntry
    {
        $clean = [];
        $dr = 0;
        $cr = 0;
        foreach ($lines as $l) {
            $debit = round((float) ($l['debit'] ?? 0), 2);
            $credit = round((float) ($l['credit'] ?? 0), 2);
            if ($debit == 0 && $credit == 0) {
                continue;
            }
            if ($debit < 0 || $credit < 0) {
                // قيم سالبة تنقلب للجهة المقابلة
                [$debit, $credit] = [max(0, $debit) + max(0, -$credit), max(0, $credit) + max(0, -$debit)];
            }
            $clean[] = [
                'account_id' => $this->resolve($l['account'] ?? $l['account_id']),
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $l['memo'] ?? null,
                'cost_center_id' => $l['cost_center_id'] ?? null,
            ];
            $dr += $debit;
            $cr += $credit;
        }

        if (count($clean) < 2 || abs(round($dr - $cr, 2)) > 0.009) {
            throw ValidationException::withMessages([
                'lines' => sprintf('القيد غير متوازن: مدين %.2f / دائن %.2f', $dr, $cr),
            ]);
        }

        $entry = JournalEntry::create([
            'number' => Numbering::next('journal'),
            'date' => $date,
            'description' => $description,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'total' => round($dr, 2),
            'user_id' => $userId ?? auth()->id(),
        ]);
        foreach ($clean as $c) {
            $entry->lines()->create($c + ['company_id' => $entry->company_id]);
        }

        return $entry->load('lines.account');
    }

    /** حذف قيود مستند (عند الإلغاء أو التعديل) */
    public function remove(string $sourceType, int $sourceId): void
    {
        JournalEntry::where('source_type', $sourceType)->where('source_id', $sourceId)->get()->each(function ($e) {
            $e->lines()->delete();
            $e->delete();
        });
    }

    public function resolve(Account|int|string $acc): int
    {
        if ($acc instanceof Account) {
            return $acc->id;
        }
        if (is_int($acc) || ctype_digit((string) $acc)) {
            return Account::findOrFail((int) $acc)->id;
        }

        return Account::bySystemKey($acc)->id;
    }
}
