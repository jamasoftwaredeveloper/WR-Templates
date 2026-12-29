<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Database\SyncColumns;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            SyncColumns::reference($table, 'payment_status_id', 'statuses', optional: true);
            $table->string('invoice_number', 50)->nullable()->index();
            $table->date('billing_date')->nullable()->index();
            $table->bigInteger('subtotal')->nullable();
            $table->bigInteger('tax_value')->nullable();
            $table->bigInteger('total')->nullable();
            $table->bigInteger('employer_payment')->nullable();
            $table->bigInteger('operative_cost')->nullable();
            $table->bigInteger('net_income')->nullable();
            $table->date('payment_date')->nullable();
            SyncColumns::reference($table, 'payment_method_id', 'payment_methods', optional: true);
            $table->string('receipt_number', 50)->nullable();
            $table->boolean('is_tax_exempt')->default(false);
            SyncColumns::reference($table, 'certificate_status_id', 'statuses', optional: true);
        });

        SyncColumns::create('sheet_rows', function (Blueprint $table): void {
            SyncColumns::reference($table, 'status_id', 'statuses', optional: true);
            SyncColumns::reference($table, 'building_id', 'buildings', optional: true);
            SyncColumns::reference($table, 'service_type_id', 'service_types', optional: true);
            $table->text('description')->nullable();
            $table->string('invoice_number', 50)->nullable()->index();
            SyncColumns::reference($table, 'po_status_id', 'statuses', optional: true);
            $table->string('po_number', 50)->nullable();
            $table->date('submission_date')->nullable();
            $table->bigInteger('subtotal')->nullable();
            $table->bigInteger('tax_value')->nullable();
            $table->bigInteger('total')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->string('estimate_number', 50)->nullable();
            $table->text('comment')->nullable();
            $table->uuid('template_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheet_rows');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_status_id');
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropConstrainedForeignId('certificate_status_id');
            $table->dropColumn([
                'invoice_number', 'billing_date', 'subtotal', 'tax_value', 'total',
                'employer_payment', 'operative_cost', 'net_income', 'payment_date',
                'receipt_number', 'is_tax_exempt',
            ]);
        });
    }
};
