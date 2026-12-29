<?php

declare(strict_types=1);

namespace Wr\Core\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\AlertRule;
use Wr\Core\Models\Building;
use Wr\Core\Models\Company;
use Wr\Core\Models\PaymentMethod;
use Wr\Core\Models\ProjectType;
use Wr\Core\Models\Role;
use Wr\Core\Models\ServiceType;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;

/**
 * Initial catalogs and roles.
 * Skips seeding once any data exists so user edits are never overwritten.
 */
class CoreSeeder extends Seeder
{
    private const GREEN = '#22C55E';
    private const YELLOW = '#FACC15';
    private const RED = '#EF4444';
    private const PINK = '#F472B6';
    private const PURPLE = '#A855F7';
    private const BLUE = '#3B82F6';
    private const GRAY = '#9CA3AF';

    public function run(SaveCatalog $save): void
    {
        DB::transaction(function () use ($save): void {
            if (! Role::withTrashed()->exists()) {
                $this->roles();
            }

            if (! Status::withTrashed()->exists()) {
                $this->catalogs($save);
            }
        });
    }

    private function roles(): void
    {
        $names = ['super_admin' => 'Super admin', 'admin' => 'Admin', 'standard' => 'Standard'];

        foreach (DefaultRole::cases() as $default) {
            $role = new Role(['name' => $names[$default->value], 'key' => $default->value, 'rank' => $default->rank()]);
            $role->forceFill(['is_system' => true])->save();

            foreach ($default->permissions() as $permission) {
                $role->permissions()->create(['permission' => $permission]);
            }
        }
    }

    private function catalogs(SaveCatalog $save): void
    {
        $tax = $save->handle(Tax::class, ['name' => 'Sales tax', 'rate' => 8875]);

        $companies = [
            'Avalon' => [
                'Avalon Willoughby / Dobro', 'AVA High Line', 'Bowery I', 'Avalon Bowery II', 'Avalon West Chelsea',
                'AVA Fort Greene', 'Avalon Brooklyn Bay', 'Avalon Morningside Park', 'AVA White Plains',
                'Avalon Riverview', 'Avalon Clinton N', 'Avalon Clinton S',
            ],
            'Brookfield Properties' => [
                'Third at Bankside', 'Lincoln', 'One Blue Slip', 'Two Blue Slip', 'Bell Slip', 'The Eugene', '5 Lincoln Ave',
            ],
        ];

        foreach ($companies as $name => $buildings) {
            $company = $save->handle(Company::class, ['name' => $name, 'charges_tax' => true, 'tax_ids' => [$tax->id]]);

            foreach ($buildings as $building) {
                $save->handle(Building::class, ['name' => $building, 'company_id' => $company->id]);
            }
        }

        $this->names($save, ProjectType::class, [
            'Ext. Window Cleaning', 'Building Maintenance', 'Inspection and Repair', 'Painting',
            'Flooring', 'Cleaning', 'Glass/Mirror Replacement',
        ]);

        $this->names($save, ServiceType::class, [
            'EX WC', 'Pressure Washing', 'Post Construction WC', 'Unit Apartment', 'Glass Restoration',
            'Building Maintenance', 'Inspection and Repair', 'Painting', 'Flooring', 'Cleaning',
            'Paint and Cleaning', 'Glass/Mirror Replacement', 'Inspection', 'Repair', 'Entire Floor', 'Floor Repair',
            'Ext. Window Project', 'Unit Window Cleaning', 'Cleaning Apt', 'Paint', 'Sheetrock',
        ]);

        $this->names($save, PaymentMethod::class, ['Check', 'Bank Transfer', 'Cash', 'OPS', 'Money Order']);

        $this->statuses($save, StatusScope::Project, [
            ['Estimate', StatusEffect::None, self::GRAY],
            ['Estimate Not Finished', StatusEffect::None, self::YELLOW],
            ['Not Approved', StatusEffect::None, self::RED],
            ['Approved', StatusEffect::None, self::BLUE],
            ['Scheduled', StatusEffect::None, self::PURPLE],
            ['In Process', StatusEffect::InProgress, self::YELLOW],
            ['Finished', StatusEffect::Finished, self::GREEN],
            ['Canceled', StatusEffect::Canceled, self::GRAY],
        ]);

        $this->statuses($save, StatusScope::Payment, [
            ['Invoiced', StatusEffect::None, self::BLUE],
            ['In Process', StatusEffect::InProgress, self::YELLOW],
            ['Follow-up', StatusEffect::None, self::PURPLE],
            ['Delayed', StatusEffect::None, self::RED],
            ['Paid', StatusEffect::Paid, self::GREEN],
            ['No Apply', StatusEffect::NotApplicable, self::GRAY],
            ['Canceled', StatusEffect::Canceled, self::GRAY],
        ]);

        $this->statuses($save, StatusScope::PurchaseOrder, [
            ['Pending PO#', StatusEffect::None, self::YELLOW],
            ['Done', StatusEffect::Finished, self::GREEN],
            ['Not in System', StatusEffect::NotApplicable, self::GRAY],
        ]);

        $this->statuses($save, StatusScope::Certificate, [
            ['Requested', StatusEffect::None, self::YELLOW],
            ['Received', StatusEffect::Finished, self::GREEN],
        ]);

        $alerts = [
            ['Payment delayed over 15 days', AlertKind::PaymentDelay, 15, AlertSeverity::Warning, self::YELLOW],
            ['Payment delayed over 25 days', AlertKind::PaymentDelay, 25, AlertSeverity::Critical, self::RED],
            ['Certificate pending over 5 days', AlertKind::CertificatePending, 5, AlertSeverity::Warning, self::YELLOW],
            ['Certificate pending over 8 days', AlertKind::CertificatePending, 8, AlertSeverity::Critical, self::RED],
            ['Finished project without invoice number', AlertKind::FinishedWithoutInvoice, null, AlertSeverity::Critical, self::RED],
            ['Negative net income', AlertKind::NegativeProfit, null, AlertSeverity::Warning, self::PINK],
        ];

        foreach ($alerts as [$name, $kind, $threshold, $severity, $color]) {
            $save->handle(AlertRule::class, compact('name', 'kind', 'severity', 'color') + ['threshold_days' => $threshold]);
        }
    }

    private function names(SaveCatalog $save, string $class, array $names): void
    {
        foreach ($names as $name) {
            $save->handle($class, ['name' => $name]);
        }
    }

    private function statuses(SaveCatalog $save, StatusScope $scope, array $statuses): void
    {
        foreach ($statuses as $position => [$name, $effect, $color]) {
            $save->handle(Status::class, compact('scope', 'name', 'effect', 'color', 'position'));
        }
    }
}
