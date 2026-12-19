<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All money columns are integers in minor units (pence / cents).
 * Percentages are integers in basis points (2000 = 20.00%).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->char('currency', 3);
            $table->timestamps();
            $table->index(['organisation_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->bigInteger('unit_price');
            $table->char('currency', 3);
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->timestamps();
        });

        // One row per (organisation, document type, year). Locked with SELECT ... FOR UPDATE
        // when a number is issued, so two concurrent "send" calls cannot get the same number.
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 8);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['organisation_id', 'type', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('number', 32)->nullable();
            $table->string('status', 20)->default('draft');
            $table->char('currency', 3);
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('tax_total')->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('amount_paid')->default(0);
            $table->bigInteger('amount_credited')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            // Final safety net for the number sequence.
            $table->unique(['organisation_id', 'number']);
            $table->index(['organisation_id', 'status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->unsignedInteger('discount_bp')->default(0);
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->bigInteger('gross_amount');
            $table->bigInteger('discount_amount');
            $table->bigInteger('net_amount');
            $table->bigInteger('tax_amount');
            $table->bigInteger('total_amount');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->date('paid_on');
            $table->string('method', 30)->default('bank_transfer');
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('number', 32);
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->string('reason');
            $table->date('issued_on');
            $table->timestamps();
            $table->unique(['organisation_id', 'number']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            // Groups line/payment/credit-note events under their invoice for the history endpoint.
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('number_sequences');
        Schema::dropIfExists('products');
        Schema::dropIfExists('customers');
    }
};
