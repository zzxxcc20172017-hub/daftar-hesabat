<?php

namespace App\Support;

use App\Models;

/**
 * سجل الموارد البسيطة (CRUD) التي تُدار من ResourceController واحد.
 * model, perm (الوحدة), search (حقول البحث), with (العلاقات), order, rules (قواعد التحقق), filters (فلاتر مسموحة)
 */
class Resources
{
    public static function all(): array
    {
        $party = [
            'name' => 'required|string|max:190',
            'code' => 'nullable|string|max:40',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email',
            'vat_number' => 'nullable|string|max:20',
            'cr_number' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:80',
            'address' => 'nullable|string|max:250',
            'opening_balance' => 'nullable|numeric',
            'notes' => 'nullable|string',
            'active' => 'boolean',
        ];

        return [
            'customers' => [
                'model' => Models\Customer::class, 'perm' => ['customers', 'sales', 'pos', 'crm'],
                'search' => ['name', 'phone', 'code', 'vat_number'], 'order' => 'name',
                'rules' => $party + ['credit_limit' => 'nullable|numeric', 'loyalty_points' => 'nullable|integer', 'group' => 'nullable|string|max:60'],
                'code' => 'customer',
            ],
            'suppliers' => [
                'model' => Models\Supplier::class, 'perm' => ['suppliers', 'purchases'],
                'search' => ['name', 'phone', 'code', 'vat_number'], 'order' => 'name',
                'rules' => $party, 'code' => 'supplier',
            ],
            'categories' => [
                'model' => Models\Category::class, 'perm' => ['inventory'], 'search' => ['name'], 'order' => 'name',
                'rules' => ['name' => 'required|string|max:120'],
            ],
            'warehouses' => [
                'model' => Models\Warehouse::class, 'perm' => ['inventory'], 'search' => ['name'], 'order' => 'name',
                'rules' => ['name' => 'required|string|max:120', 'location' => 'nullable|string', 'is_default' => 'boolean'],
            ],
            'products' => [
                'model' => Models\Product::class, 'perm' => ['inventory', 'sales', 'pos', 'purchases'],
                'search' => ['name', 'sku', 'barcode'], 'order' => 'name', 'with' => ['category:id,name'],
                'filters' => ['category_id', 'type', 'active', 'barcode'],
                'rules' => [
                    'name' => 'required|string|max:190', 'name_en' => 'nullable|string|max:190',
                    'type' => 'in:product,service', 'sku' => 'nullable|string|max:60', 'barcode' => 'nullable|string|max:60',
                    'unit' => 'nullable|string|max:30', 'category_id' => 'nullable|integer',
                    'sale_price' => 'nullable|numeric|min:0', 'cost_price' => 'nullable|numeric|min:0',
                    'tax_rate' => 'nullable|numeric|min:0|max:100', 'price_includes_tax' => 'boolean',
                    'min_stock' => 'nullable|numeric', 'active' => 'boolean', 'description' => 'nullable|string',
                ],
                'code' => 'product', 'code_field' => 'sku',
            ],
            'cost_centers' => [
                'model' => Models\CostCenter::class, 'perm' => ['accounting'], 'search' => ['name', 'code'], 'order' => 'code',
                'rules' => ['name' => 'required|string|max:120', 'code' => 'nullable|string|max:20', 'active' => 'boolean'],
            ],
            'accounts' => [
                'model' => Models\Account::class, 'perm' => ['accounting', 'sales', 'purchases', 'hr'],
                'search' => ['name', 'code'], 'order' => 'code', 'filters' => ['type', 'is_group', 'parent_id', 'system_key'],
                'rules' => [
                    'code' => 'required|string|max:20', 'name' => 'required|string|max:190', 'name_en' => 'nullable|string',
                    'type' => 'required|in:asset,liability,equity,revenue,expense', 'parent_id' => 'nullable|integer',
                    'is_group' => 'boolean', 'active' => 'boolean',
                ],
                'per_page' => 500,
            ],
            'departments' => [
                'model' => Models\Department::class, 'perm' => ['hr'], 'search' => ['name'], 'order' => 'name',
                'rules' => ['name' => 'required|string|max:120', 'manager_id' => 'nullable|integer'],
            ],
            'employees' => [
                'model' => Models\Employee::class, 'perm' => ['hr'], 'search' => ['name', 'code', 'phone', 'job_title'],
                'order' => 'name', 'with' => ['department:id,name'], 'filters' => ['department_id', 'status'],
                'rules' => [
                    'name' => 'required|string|max:190', 'code' => 'nullable|string|max:40', 'department_id' => 'nullable|integer',
                    'job_title' => 'nullable|string|max:120', 'phone' => 'nullable|string', 'email' => 'nullable|email',
                    'nationality' => 'nullable|string', 'id_number' => 'nullable|string|max:30',
                    'hire_date' => 'nullable|date', 'contract_end' => 'nullable|date',
                    'basic_salary' => 'nullable|numeric|min:0', 'housing_allowance' => 'nullable|numeric|min:0',
                    'transport_allowance' => 'nullable|numeric|min:0', 'other_allowance' => 'nullable|numeric|min:0',
                    'gosi_deduction' => 'nullable|numeric|min:0', 'annual_leave_days' => 'nullable|numeric',
                    'bank_iban' => 'nullable|string|max:34', 'status' => 'in:active,on_leave,terminated',
                ],
                'code' => 'employee',
            ],
            'attendances' => [
                'model' => Models\Attendance::class, 'perm' => ['hr'], 'search' => [], 'order' => '-date',
                'with' => ['employee:id,name'], 'filters' => ['employee_id', 'date', 'status'],
                'rules' => [
                    'employee_id' => 'required|integer', 'date' => 'required|date', 'check_in' => 'nullable|date_format:H:i',
                    'check_out' => 'nullable|date_format:H:i', 'status' => 'in:present,absent,late,leave', 'notes' => 'nullable|string',
                ],
            ],
            'leaves' => [
                'model' => Models\Leave::class, 'perm' => ['hr'], 'search' => [], 'order' => '-from_date',
                'with' => ['employee:id,name'], 'filters' => ['employee_id', 'status', 'type'],
                'rules' => [
                    'employee_id' => 'required|integer', 'type' => 'in:annual,sick,unpaid,other',
                    'from_date' => 'required|date', 'to_date' => 'required|date|after_or_equal:from_date',
                    'status' => 'in:pending,approved,rejected', 'reason' => 'nullable|string',
                ],
            ],
            'appointments' => [
                'model' => Models\Appointment::class, 'perm' => ['crm', 'customers'], 'search' => ['title'], 'order' => 'starts_at',
                'with' => ['customer:id,name,phone', 'employee:id,name'], 'filters' => ['customer_id', 'status', 'employee_id'],
                'rules' => [
                    'title' => 'required|string|max:190', 'customer_id' => 'nullable|integer', 'employee_id' => 'nullable|integer',
                    'starts_at' => 'required|date', 'duration_minutes' => 'nullable|integer|min:5',
                    'status' => 'in:scheduled,done,cancelled,no_show', 'notes' => 'nullable|string',
                ],
            ],
            'customer_notes' => [
                'model' => Models\CustomerNote::class, 'perm' => ['crm', 'customers'], 'search' => ['body'], 'order' => '-id',
                'with' => ['customer:id,name', 'user:id,name'], 'filters' => ['customer_id', 'kind'],
                'rules' => [
                    'customer_id' => 'required|integer', 'kind' => 'in:note,call,visit,whatsapp',
                    'body' => 'required|string', 'follow_up_date' => 'nullable|date',
                ],
            ],
        ];
    }

    public static function get(string $name): array
    {
        $all = self::all();
        abort_unless(isset($all[$name]), 404, 'مورد غير معروف');

        return $all[$name];
    }
}
