<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Validation\ValidationException;

/** حركة المخزون وتكلفة المتوسط المرجح. */
class Stock
{
    public function defaultWarehouseId(): int
    {
        return (Warehouse::where('is_default', true)->first() ?? Warehouse::firstOrFail())->id;
    }

    public function qty(int $productId, ?int $warehouseId = null): float
    {
        $q = StockLevel::where('product_id', $productId);
        if ($warehouseId) {
            $q->where('warehouse_id', $warehouseId);
        }

        return (float) $q->sum('qty');
    }

    /**
     * $qty موجب = دخول، سالب = خروج. في الدخول يُحدَّث متوسط التكلفة.
     * يرجع تكلفة الوحدة المستخدمة.
     */
    public function move(Product $product, int $warehouseId, float $qty, string $type, ?float $unitCost = null, ?string $refType = null, ?int $refId = null, ?string $date = null, bool $allowNegative = true): float
    {
        if (! $product->isStocked() || $qty == 0) {
            return (float) $product->cost_price;
        }

        if ($qty > 0 && $unitCost !== null && in_array($type, ['purchase', 'opening', 'adjustment', 'return_in'])) {
            $onHand = max(0, $this->qty($product->id));
            $newQty = $onHand + $qty;
            if ($newQty > 0 && $type !== 'return_in') {
                $product->cost_price = round((($onHand * $product->cost_price) + ($qty * $unitCost)) / $newQty, 4);
                $product->save();
            }
        }

        $cost = $unitCost ?? (float) $product->cost_price;

        $level = StockLevel::firstOrCreate(['product_id' => $product->id, 'warehouse_id' => $warehouseId], ['qty' => 0]);
        if (! $allowNegative && $qty < 0 && $level->qty + $qty < -0.0001) {
            throw ValidationException::withMessages(['qty' => "الكمية غير كافية للصنف {$product->name} (المتوفر {$level->qty})"]);
        }
        $level->qty = round($level->qty + $qty, 3);
        $level->save();

        StockMovement::create([
            'product_id' => $product->id,
            'warehouse_id' => $warehouseId,
            'date' => $date ?? now()->toDateString(),
            'type' => $type,
            'qty' => $qty,
            'unit_cost' => $cost,
            'ref_type' => $refType,
            'ref_id' => $refId,
        ]);

        return $cost;
    }

    /** عكس كل حركات مستند (عند الإلغاء) */
    public function reverse(string $refType, int $refId): void
    {
        StockMovement::where('ref_type', $refType)->where('ref_id', $refId)->get()->each(function (StockMovement $m) {
            $level = StockLevel::where('product_id', $m->product_id)->where('warehouse_id', $m->warehouse_id)->first();
            if ($level) {
                $level->qty = round($level->qty - $m->qty, 3);
                $level->save();
            }
            $m->delete();
        });
    }
}
