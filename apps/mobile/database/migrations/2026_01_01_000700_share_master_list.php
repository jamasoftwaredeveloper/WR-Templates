<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $catalogs = [
        'companies', 'taxes', 'buildings', 'project_types', 'service_types',
        'payment_methods', 'statuses', 'alert_rules',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('templates') || ! Schema::hasColumn('companies', 'template_id')) {
            return;
        }

        $this->mergeDuplicates();

        foreach ($this->catalogs as $table) {
            DB::table($table)->update(['template_id' => null]);
        }

        DB::table('templates')->where('sheet', 'catalogs')->delete();
    }

    public function down(): void
    {
        //
    }

    private function mergeDuplicates(): void
    {
        $this->merge('taxes', ['normalized_name'], [
            ['company_taxes', 'tax_id'],
            ['invoice_taxes', 'tax_id'],
        ]);
        $this->merge('companies', ['normalized_name'], [
            ['buildings', 'company_id'],
            ['projects', 'company_id'],
            ['invoices', 'company_id'],
            ['company_taxes', 'company_id'],
        ]);
        $this->uniqueLinks('company_taxes', ['company_id', 'tax_id']);
        $this->merge('buildings', ['company_id', 'normalized_name'], [
            ['projects', 'building_id'],
            ['invoice_items', 'building_id'],
            ['building_aliases', 'building_id'],
        ]);
        $this->uniqueLinks('building_aliases', ['building_id', 'normalized_alias']);
        $this->merge('project_types', ['normalized_name'], [
            ['projects', 'project_type_id'],
        ]);
        $this->merge('service_types', ['normalized_name'], [
            ['projects', 'service_type_id'],
            ['invoice_items', 'service_type_id'],
        ]);
        $this->merge('payment_methods', ['normalized_name'], [
            ['payments', 'payment_method_id'],
        ]);
        $this->merge('statuses', ['scope', 'normalized_name'], [
            ['projects', 'status_id'],
            ['invoices', 'payment_status_id'],
            ['invoices', 'status_before_paid_id'],
            ['invoices', 'po_status_id'],
            ['exemption_certificates', 'status_id'],
        ]);
        $this->merge('alert_rules', ['normalized_name'], []);
    }

    /**
     * @param  list<string>  $keys
     * @param  list<array{0: string, 1: string}>  $references
     */
    private function merge(string $table, array $keys, array $references): void
    {
        $groups = [];

        foreach (DB::table($table)->orderBy('created_at')->orderBy('id')->get() as $row) {
            $groups[implode('|', array_map(fn (string $key) => (string) $row->{$key}, $keys))][] = $row;
        }

        foreach ($groups as $rows) {
            $keep = array_shift($rows);

            foreach ($rows as $duplicate) {
                foreach ($references as [$target, $column]) {
                    if (Schema::hasTable($target) && Schema::hasColumn($target, $column)) {
                        DB::table($target)->where($column, $duplicate->id)->update([$column => $keep->id]);
                    }
                }

                DB::table($table)->where('id', $duplicate->id)->delete();
            }
        }
    }

    /** @param  list<string>  $keys */
    private function uniqueLinks(string $table, array $keys): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $seen = [];

        foreach (DB::table($table)->orderBy('id')->get() as $row) {
            $key = implode('|', array_map(fn (string $column) => (string) $row->{$column}, $keys));

            if (isset($seen[$key])) {
                DB::table($table)->where('id', $row->id)->delete();

                continue;
            }

            $seen[$key] = true;
        }
    }
};
