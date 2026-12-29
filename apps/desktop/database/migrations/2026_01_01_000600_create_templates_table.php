<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('sheet', 40);
            $table->unsignedSmallInteger('year');
            $table->string('label', 80);
            $table->timestamps();
            $table->unique(['sheet', 'year']);
        });

        if (! Schema::hasTable('companies') || ! Schema::hasColumn('companies', 'template_id')) {
            return;
        }

        $year = 2026;
        $labels = [
            'projects' => 'WR GENERAL',
            'avalon' => 'Avalon',
            'brookfield' => 'Brookfield Properties',
        ];
        $ids = [];

        foreach ($labels as $sheet => $name) {
            $ids[$sheet] = (string) Str::uuid7();
            DB::table('templates')->insert([
                'id' => $ids[$sheet],
                'sheet' => $sheet,
                'year' => $year,
                'label' => $name.' '.$year,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('projects')->whereNull('template_id')->update(['template_id' => $ids['projects']]);

        $avalon = DB::table('companies')->where('name', 'Avalon')->value('id');
        $brookfield = DB::table('companies')->where('name', 'Brookfield Properties')->value('id');

        if ($avalon) {
            DB::table('invoices')->whereNull('template_id')->where('company_id', $avalon)->update(['template_id' => $ids['avalon']]);
        }

        if ($brookfield) {
            DB::table('invoices')->whereNull('template_id')->where('company_id', $brookfield)->update(['template_id' => $ids['brookfield']]);
        }

        DB::table('invoices')->whereNull('template_id')->update(['template_id' => $ids['projects']]);
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
