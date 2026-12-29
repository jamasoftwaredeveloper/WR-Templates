<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Wr\Core\Domain\SheetTotals;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices') || ! Schema::hasColumn('projects', 'invoice_number')) {
            return;
        }

        foreach (DB::table('invoice_items')->whereNotNull('project_id')->whereNull('deleted_at')->get() as $item) {
            $invoice = DB::table('invoices')->where('id', $item->invoice_id)->whereNull('deleted_at')->first();

            if ($invoice === null) {
                continue;
            }

            $project = DB::table('projects')->where('id', $item->project_id)->first();

            if ($project === null || filled($project->invoice_number)) {
                continue;
            }

            DB::table('projects')->where('id', $project->id)->update([
                'invoice_number' => $invoice->number,
                'billing_date' => $invoice->billing_date,
                'payment_status_id' => $invoice->payment_status_id,
                'subtotal' => $invoice->subtotal ?: null,
                'tax_value' => $invoice->tax_total ?: null,
                'total' => $invoice->total ?: null,
                'is_tax_exempt' => $invoice->is_tax_exempt,
            ]);
        }

        if (! Schema::hasTable('sheet_rows') || ! Schema::hasTable('templates')) {
            return;
        }

        foreach (DB::table('invoices')->whereNull('deleted_at')->get() as $invoice) {
            $template = $invoice->template_id ? DB::table('templates')->where('id', $invoice->template_id)->first() : null;

            if ($template === null || ! in_array($template->sheet, ['avalon', 'brookfield'], true)) {
                continue;
            }

            $items = DB::table('invoice_items')->where('invoice_id', $invoice->id)->whereNull('deleted_at')->orderBy('position')->get();

            if ($items->isEmpty()) {
                $items = collect([(object) [
                    'building_id' => null,
                    'service_type_id' => null,
                    'description' => null,
                    'subtotal' => $invoice->subtotal,
                ]]);
            }

            foreach ($items as $item) {
                $subtotal = $item->subtotal ?: null;
                $totals = SheetTotals::forRow($subtotal === null ? null : (int) $subtotal);

                DB::table('sheet_rows')->insert([
                    'id' => (string) Str::uuid7(),
                    'status_id' => $invoice->payment_status_id,
                    'building_id' => $item->building_id,
                    'service_type_id' => $item->service_type_id,
                    'description' => $item->description,
                    'invoice_number' => $invoice->number,
                    'po_status_id' => $invoice->po_status_id,
                    'po_number' => $invoice->po_number,
                    'submission_date' => $invoice->submission_date,
                    'subtotal' => $subtotal,
                    'tax_value' => $totals['tax_value'],
                    'total' => $totals['total'],
                    'follow_up_date' => null,
                    'estimate_number' => null,
                    'comment' => $invoice->comment,
                    'template_id' => $invoice->template_id,
                    'version' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
