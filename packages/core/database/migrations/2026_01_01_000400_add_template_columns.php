<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'companies', 'taxes', 'buildings', 'project_types', 'service_types',
            'payment_methods', 'statuses', 'alert_rules', 'projects', 'invoices',
        ] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->uuid('template_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'invoices', 'projects', 'alert_rules', 'statuses', 'payment_methods',
            'service_types', 'project_types', 'buildings', 'taxes', 'companies',
        ] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('template_id');
            });
        }
    }
};
