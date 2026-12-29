<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Database\SyncColumns;

/* Money columns are integer cents. invoice_items.quantity is in thousandths. */
return new class extends Migration
{
    public function up(): void
    {
        SyncColumns::create('projects', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_number')->nullable()->index();
            SyncColumns::reference($table, 'company_id', 'companies');
            SyncColumns::reference($table, 'building_id', 'buildings', optional: true);
            SyncColumns::reference($table, 'project_type_id', 'project_types', optional: true);
            SyncColumns::reference($table, 'service_type_id', 'service_types', optional: true);
            SyncColumns::reference($table, 'status_id', 'statuses');
            $table->text('description')->nullable();
            $table->string('estimate_number', 50)->nullable();
            $table->date('start_date')->nullable()->index();
            $table->date('end_date')->nullable();
        });

        SyncColumns::create('invoices', function (Blueprint $table): void {
            SyncColumns::reference($table, 'company_id', 'companies');
            $table->string('number', 50)->nullable()->index();
            SyncColumns::reference($table, 'payment_status_id', 'statuses');
            // Status restored when a settled invoice stops being covered by its payments.
            SyncColumns::reference($table, 'status_before_paid_id', 'statuses', optional: true);
            $table->date('billing_date')->nullable()->index();
            $table->date('submission_date')->nullable();
            SyncColumns::reference($table, 'po_status_id', 'statuses', optional: true);
            $table->string('po_number', 50)->nullable();
            $table->boolean('charges_tax')->default(false);
            $table->boolean('is_tax_exempt')->default(false);
            SyncColumns::money($table, 'subtotal');
            SyncColumns::money($table, 'discount');
            SyncColumns::money($table, 'tax_total');
            SyncColumns::money($table, 'total');
            $table->text('comment')->nullable();
        });

        SyncColumns::create('invoice_items', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices');
            SyncColumns::reference($table, 'project_id', 'projects', optional: true);
            SyncColumns::reference($table, 'building_id', 'buildings', optional: true);
            SyncColumns::reference($table, 'service_type_id', 'service_types', optional: true);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('quantity')->default(1000);
            SyncColumns::money($table, 'unit_price');
            SyncColumns::money($table, 'subtotal');
            $table->unsignedInteger('position')->default(0);
        });

        SyncColumns::create('invoice_taxes', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices');
            SyncColumns::reference($table, 'tax_id', 'taxes', optional: true);
            $table->string('name');
            $table->unsignedInteger('rate');
            SyncColumns::money($table, 'amount');
        });

        SyncColumns::create('costs', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices');
            SyncColumns::reference($table, 'project_id', 'projects', optional: true);
            $table->string('type', 20);
            SyncColumns::money($table, 'amount');
            $table->string('description', 500)->nullable();
            $table->date('incurred_on')->nullable();
        });

        SyncColumns::create('payments', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices');
            $table->date('paid_at')->index();
            SyncColumns::money($table, 'amount');
            SyncColumns::reference($table, 'payment_method_id', 'payment_methods', optional: true);
            $table->string('receipt_number', 50)->nullable();
        });

        SyncColumns::create('exemption_certificates', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices');
            SyncColumns::reference($table, 'status_id', 'statuses');
            $table->date('requested_on')->nullable();
            $table->date('received_on')->nullable();
            $table->string('reference', 100)->nullable();
        });

        SyncColumns::create('follow_ups', function (Blueprint $table): void {
            SyncColumns::reference($table, 'invoice_id', 'invoices', optional: true);
            SyncColumns::reference($table, 'project_id', 'projects', optional: true);
            $table->date('followed_up_on');
            $table->date('next_follow_up_on')->nullable()->index();
            $table->text('note');
            SyncColumns::reference($table, 'user_id', 'users', optional: true);
        });
    }

    public function down(): void
    {
        $tables = [
            'follow_ups', 'exemption_certificates', 'payments', 'costs',
            'invoice_taxes', 'invoice_items', 'invoices', 'projects',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
