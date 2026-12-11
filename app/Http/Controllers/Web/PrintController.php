<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** طباعة الفاتورة (A4 أو حراري 80مم) عبر رابط موقّع يمكن مشاركته مع العميل. */
class PrintController extends Controller
{
    public function invoice(Request $r, string $invoice)
    {
        $inv = Invoice::withoutGlobalScopes()->where('uuid', $invoice)->firstOrFail();
        app(Tenant::class)->set($inv->company);
        $inv->load(['items', 'customer', 'company']);

        return view($r->query('size') === 'thermal' ? 'print.thermal' : 'print.invoice', [
            'inv' => $inv,
            'c' => $inv->company,
            'title' => match ($inv->type) {
                'quote' => 'عرض سعر', 'credit_note' => 'إشعار دائن',
                default => $inv->customer?->vat_number ? 'فاتورة ضريبية' : 'فاتورة ضريبية مبسطة',
            },
        ]);
    }
}
