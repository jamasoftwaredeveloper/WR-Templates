<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Database\SyncColumns;

return new class extends Migration
{
    public function up(): void
    {
        SyncColumns::catalog('companies', function (Blueprint $table): void {
            SyncColumns::named($table);
            $table->string('contact')->nullable();
            $table->string('address', 500)->nullable();
            $table->boolean('charges_tax')->default(false);
        });

        SyncColumns::catalog('taxes', function (Blueprint $table): void {
            SyncColumns::named($table);
            $table->unsignedInteger('rate');
        });

        SyncColumns::create('company_taxes', function (Blueprint $table): void {
            SyncColumns::reference($table, 'company_id', 'companies');
            SyncColumns::reference($table, 'tax_id', 'taxes');
            $table->index(['company_id', 'tax_id']);
        });

        SyncColumns::catalog('buildings', function (Blueprint $table): void {
            SyncColumns::reference($table, 'company_id', 'companies', optional: true);
            SyncColumns::named($table);
            $table->string('address', 500)->nullable();
        });

        SyncColumns::create('building_aliases', function (Blueprint $table): void {
            SyncColumns::reference($table, 'building_id', 'buildings');
            $table->string('alias');
            $table->string('normalized_alias')->index();
        });

        foreach (['project_types', 'service_types', 'payment_methods'] as $name) {
            SyncColumns::catalog($name, fn (Blueprint $table) => SyncColumns::named($table));
        }

        SyncColumns::catalog('statuses', function (Blueprint $table): void {
            $table->string('scope', 20);
            SyncColumns::named($table);
            $table->string('color', 20)->nullable();
            $table->string('effect', 20)->default('none');
            $table->unsignedInteger('position')->default(0);
            $table->index(['scope', 'effect']);
        });

        SyncColumns::catalog('alert_rules', function (Blueprint $table): void {
            SyncColumns::named($table);
            $table->string('kind', 40);
            $table->unsignedInteger('threshold_days')->nullable();
            $table->string('color', 20);
            $table->string('severity', 20);
        });
    }

    public function down(): void
    {
        $tables = [
            'alert_rules', 'statuses', 'payment_methods', 'service_types', 'project_types',
            'building_aliases', 'buildings', 'company_taxes', 'taxes', 'companies',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
