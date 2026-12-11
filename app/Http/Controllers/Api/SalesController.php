<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Sales;
use App\Support\Owned;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** الفواتير، عروض الأسعار، الإشعارات الدائنة، ونقطة البيع */
class SalesController extends Controller
{
    public function __construct(private Sales $sales) {}

    private function rules(): array
    {
        return Owned::apply([
            'type' => 'in:invoice,quote,credit_note',
            'customer_id' => 'nullable|integer',
            'warehouse_id' => 'nullable|integer',
            'cost_center_id' => 'nullable|integer',
            'related_invoice_id' => 'nullable|integer',
            'date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'is_pos' => 'boolean',
            'prices_include_tax' => 'boolean',
            'issue' => 'boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.description' => 'nullable|string|max:250',
            'items.*.qty' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'payment' => 'nullable|array',
            'payment.amount' => 'nullable|numeric|min:0',
            'payment.method' => 'nullable|in:cash,card,bank,cheque',
            'payment.account_id' => 'nullable|integer',
        ]);
    }

    public function index(Request $r)
    {
        $q = Invoice::with('customer:id,name,phone')
            ->where('type', $r->query('type', 'invoice'))
            ->when($r->filled('status'), fn ($q) => $q->where('status', $r->query('status')))
            ->when($r->filled('customer_id'), fn ($q) => $q->where('customer_id', $r->query('customer_id')))
            ->when($r->filled('from'), fn ($q) => $q->where('date', '>=', $r->query('from')))
            ->when($r->filled('to'), fn ($q) => $q->where('date', '<=', $r->query('to')))
            ->when($r->boolean('pos'), fn ($q) => $q->where('is_pos', true))
            ->when($r->filled('q'), function ($q) use ($r) {
                $s = $r->query('q');
                $q->where(fn ($w) => $w->where('number', 'like', "%$s%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")));
            })
            ->latest('date')->latest('id');

        return $q->paginate(min((int) $r->query('per_page', 30), 200));
    }

    public function store(Request $r)
    {
        return response()->json($this->withLinks($this->sales->save($r->validate($this->rules()))), 201);
    }

    public function show(Invoice $invoice)
    {
        return $this->withLinks($invoice->load(['items.product:id,name,unit', 'customer', 'payments.account:id,name', 'related:id,number,type']));
    }

    public function update(Request $r, Invoice $invoice)
    {
        return $this->withLinks($this->sales->save($r->validate($this->rules()), $invoice));
    }

    public function issue(Invoice $invoice)
    {
        abort_if($invoice->type === 'quote', 422, 'عرض السعر لا يُصدر؛ حوّله إلى فاتورة.');

        return $this->withLinks($this->sales->issue($invoice)->fresh(['items', 'customer']));
    }

    public function cancel(Invoice $invoice)
    {
        return $this->sales->cancel($invoice);
    }

    public function destroy(Invoice $invoice)
    {
        abort_unless(in_array($invoice->status, ['draft', 'cancelled']) || $invoice->type === 'quote', 422, 'ألغِ الفاتورة أولاً.');
        abort_if($invoice->payments()->exists(), 422, 'توجد مدفوعات مرتبطة.');
        $invoice->delete();

        return ['ok' => true];
    }

    public function convert(Request $r, Invoice $invoice)
    {
        abort_unless($invoice->type === 'quote', 422, 'هذا ليس عرض سعر.');

        return $this->withLinks($this->sales->convertQuote($invoice->load('items'), $r->boolean('issue', true)));
    }

    public function creditNote(Request $r, Invoice $invoice)
    {
        $items = $r->validate(['items' => 'nullable|array', 'items.*.product_id' => ['nullable', 'integer', Owned::for('product_id')],
            'items.*.qty' => 'required_with:items|numeric|gt:0', 'items.*.unit_price' => 'nullable|numeric',
            'items.*.description' => 'nullable|string', 'items.*.tax_rate' => 'nullable|numeric'])['items'] ?? null;

        return $this->withLinks($this->sales->creditNote($invoice->load('items'), $items));
    }

    private function withLinks(Invoice $i): Invoice
    {
        $i->setAttribute('print_url', URL::signedRoute('print.invoice', ['invoice' => $i->uuid]));
        $i->setAttribute('print_thermal_url', URL::signedRoute('print.invoice', ['invoice' => $i->uuid, 'size' => 'thermal']));

        return $i;
    }
}
