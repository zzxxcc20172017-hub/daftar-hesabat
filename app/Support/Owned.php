<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** قاعدة تحقق: المعرّف يجب أن يكون سجلاً يخص شركة المستخدم الحالي. */
class Owned implements ValidationRule
{
    public const FIELDS = [
        'customer_id' => \App\Models\Customer::class,
        'supplier_id' => \App\Models\Supplier::class,
        'category_id' => \App\Models\Category::class,
        'employee_id' => \App\Models\Employee::class,
        'department_id' => \App\Models\Department::class,
        'manager_id' => \App\Models\Employee::class,
        'parent_id' => \App\Models\Account::class,
        'account_id' => \App\Models\Account::class,
        'paid_from_account_id' => \App\Models\Account::class,
        'warehouse_id' => \App\Models\Warehouse::class,
        'to_warehouse_id' => \App\Models\Warehouse::class,
        'cost_center_id' => \App\Models\CostCenter::class,
        'product_id' => \App\Models\Product::class,
        'invoice_id' => \App\Models\Invoice::class,
        'purchase_id' => \App\Models\Purchase::class,
        'related_invoice_id' => \App\Models\Invoice::class,
        'related_purchase_id' => \App\Models\Purchase::class,
    ];

    public function __construct(private string $model) {}

    public static function for(string $field): ?self
    {
        $base = preg_replace('/^.*\./', '', $field);

        return isset(self::FIELDS[$base]) ? new self(self::FIELDS[$base]) : null;
    }

    /** يضيف قاعدة Owned تلقائياً لكل حقل *_id معروف */
    public static function apply(array $rules): array
    {
        foreach ($rules as $field => $r) {
            if ($rule = self::for($field)) {
                $rules[$field] = array_merge(is_array($r) ? $r : explode('|', $r), [$rule]);
            }
        }

        return $rules;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! ($this->model)::whereKey($value)->exists()) {
            $fail('القيمة المختارة غير موجودة.');
        }
    }
}
