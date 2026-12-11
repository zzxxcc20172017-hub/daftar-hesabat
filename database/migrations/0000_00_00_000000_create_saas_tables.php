<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->decimal('price_monthly', 12, 2)->default(0);
            $t->decimal('price_yearly', 12, 2)->default(0);
            $t->unsignedInteger('max_users')->default(1);
            $t->unsignedInteger('max_branches')->default(1);
            $t->json('features')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('activity')->nullable();
            $t->string('vat_number', 20)->nullable();
            $t->string('cr_number', 20)->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->string('currency', 3)->default('SAR');
            $t->decimal('vat_rate', 5, 2)->default(15);
            $t->string('logo_path')->nullable();
            $t->text('invoice_footer')->nullable();
            $t->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $t->date('trial_ends_at')->nullable();
            $t->date('subscription_ends_at')->nullable();
            $t->string('status')->default('trial'); // trial | active | suspended
            $t->timestamps();
        });

        Schema::create('sequences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('key');
            $t->unsignedBigInteger('next')->default(1);
            $t->unique(['company_id', 'key']);
        });

        Schema::create('subscription_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 12, 2);
            $t->unsignedInteger('months')->default(1);
            $t->date('paid_at');
            $t->string('reference')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('plans');
    }
};
