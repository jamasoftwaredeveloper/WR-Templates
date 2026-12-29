<?php

declare(strict_types=1);

namespace App\Forms;

use App\Support\Format;
use App\Support\Options;
use InvalidArgumentException;
use Wr\Core\Enums\AlertKind;
use Wr\Core\Enums\AlertSeverity;
use Wr\Core\Enums\CostType;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Company;
use Wr\Core\Models\PaymentMethod;
use Wr\Core\Models\ProjectType;
use Wr\Core\Models\ServiceType;
use Wr\Core\Sync\Entity;

final class Schemas
{
    /** @return array<string, Entity> */
    public static function catalogs(): array
    {
        return [
            'companies' => Entity::Companies,
            'buildings' => Entity::Buildings,
            'taxes' => Entity::Taxes,
            'project-types' => Entity::ProjectTypes,
            'service-types' => Entity::ServiceTypes,
            'payment-methods' => Entity::PaymentMethods,
            'statuses' => Entity::Statuses,
            'alert-rules' => Entity::AlertRules,
        ];
    }

    public static function for(Entity $entity, ?string $companyId = null): FormSchema
    {
        $name = ['name' => 'name', 'type' => 'text', 'required' => true];
        $active = ['name' => 'is_active', 'type' => 'checkbox', 'default' => true];
        $company = self::ref('company_id', Company::class, true, live: true);
        $project = ['name' => 'project_id', 'type' => 'select', 'options' => fn (): array => Options::projects($companyId)];

        return new FormSchema($entity, match ($entity) {
            Entity::Companies => [
                $name,
                ['name' => 'contact', 'type' => 'text'],
                ['name' => 'address', 'type' => 'text', 'wide' => true],
                ['name' => 'charges_tax', 'type' => 'checkbox', 'default' => true, 'live' => true],
                ['name' => 'tax_ids', 'type' => 'multi', 'wide' => true,
                    'when' => fn (array $values): bool => (bool) ($values['charges_tax'] ?? false),
                    'options' => fn (array $values, array $original): array => Options::taxes($original['tax_ids'] ?? [])],
                $active,
            ],
            Entity::Buildings => [
                $name,
                self::ref('company_id', Company::class),
                ['name' => 'address', 'type' => 'text', 'wide' => true],
                $active,
            ],
            Entity::Taxes => [$name, ['name' => 'rate', 'type' => 'percent', 'required' => true], $active],
            Entity::ProjectTypes, Entity::ServiceTypes, Entity::PaymentMethods => [$name, $active],
            Entity::Statuses => [
                ['name' => 'scope', 'type' => 'select', 'required' => true, 'live' => true, 'locked' => true,
                    'default' => StatusScope::Project->value, 'options' => Options::enum(StatusScope::cases())],
                $name,
                ['name' => 'effect', 'type' => 'select', 'required' => true, 'default' => StatusEffect::None->value,
                    'options' => fn (array $values): array => Options::enum(
                        StatusScope::tryFrom((string) ($values['scope'] ?? ''))?->allowedEffects() ?? StatusEffect::cases(),
                    )],
                ['name' => 'color', 'type' => 'color', 'default' => '#9CA3AF'],
                ['name' => 'position', 'type' => 'number', 'default' => 0],
                $active,
            ],
            Entity::AlertRules => [
                $name,
                ['name' => 'kind', 'type' => 'select', 'required' => true, 'live' => true,
                    'default' => AlertKind::PaymentDelay->value, 'options' => Options::enum(AlertKind::cases())],
                ['name' => 'threshold_days', 'type' => 'number', 'required' => true,
                    'when' => fn (array $values): bool => AlertKind::tryFrom((string) ($values['kind'] ?? ''))?->usesThreshold() ?? false],
                ['name' => 'severity', 'type' => 'select', 'required' => true,
                    'default' => AlertSeverity::Warning->value, 'options' => Options::enum(AlertSeverity::cases())],
                ['name' => 'color', 'type' => 'color', 'required' => true, 'default' => '#FACC15'],
                $active,
            ],
            Entity::BuildingAliases => [['name' => 'alias', 'type' => 'text', 'required' => true]],
            Entity::Projects => [
                self::status('payment_status_id', StatusScope::Payment, false),
                [...self::status('status_id', StatusScope::Project, true), 'label' => 'project_status_id'],
                $company,
                ['name' => 'building_id', 'type' => 'select',
                    'options' => fn (array $values, array $original): array => Options::buildings($values['company_id'] ?: null, $original['building_id'] ?? null)],
                self::ref('project_type_id', ProjectType::class),
                self::ref('service_type_id', ServiceType::class),
                ['name' => 'description', 'type' => 'textarea', 'wide' => true],
                ['name' => 'estimate_number', 'type' => 'text'],
                ['name' => 'start_date', 'type' => 'date'],
                ['name' => 'end_date', 'type' => 'date'],
                ['name' => 'invoice_number', 'type' => 'text'],
                ['name' => 'billing_date', 'type' => 'date'],
                ['name' => 'subtotal', 'type' => 'money'],
                ['name' => 'employer_payment', 'type' => 'money'],
                ['name' => 'operative_cost', 'type' => 'money'],
                ['name' => 'payment_date', 'type' => 'date'],
                self::ref('payment_method_id', PaymentMethod::class),
                ['name' => 'receipt_number', 'type' => 'text'],
                ['name' => 'is_tax_exempt', 'type' => 'checkbox'],
                self::status('certificate_status_id', StatusScope::Certificate, false),
            ],
            Entity::SheetRows => [
                self::status('status_id', StatusScope::Payment, false),
                ['name' => 'building_id', 'type' => 'select',
                    'options' => fn (array $values, array $original): array => Options::buildings($companyId, $original['building_id'] ?? null)],
                self::ref('service_type_id', ServiceType::class),
                ['name' => 'description', 'type' => 'textarea', 'wide' => true],
                ['name' => 'invoice_number', 'type' => 'text'],
                self::status('po_status_id', StatusScope::PurchaseOrder, false),
                ['name' => 'po_number', 'type' => 'text'],
                ['name' => 'submission_date', 'type' => 'date'],
                ['name' => 'subtotal', 'type' => 'money'],
                ['name' => 'follow_up_date', 'type' => 'date'],
                ['name' => 'estimate_number', 'type' => 'text'],
                ['name' => 'comment', 'type' => 'textarea', 'wide' => true],
            ],
            Entity::Costs => [
                ['name' => 'type', 'type' => 'select', 'required' => true,
                    'default' => CostType::Employee->value, 'options' => Options::enum(CostType::cases())],
                ['name' => 'amount', 'type' => 'money', 'required' => true],
                ['name' => 'incurred_on', 'type' => 'date', 'default' => Format::todayString()],
                $project,
                ['name' => 'description', 'type' => 'text', 'wide' => true],
            ],
            Entity::Payments => [
                ['name' => 'amount', 'type' => 'money', 'required' => true],
                ['name' => 'paid_at', 'type' => 'date', 'required' => true, 'default' => Format::todayString()],
                self::ref('payment_method_id', PaymentMethod::class),
                ['name' => 'receipt_number', 'type' => 'text'],
            ],
            Entity::ExemptionCertificates => [
                self::status('status_id', StatusScope::Certificate, true),
                ['name' => 'reference', 'type' => 'text'],
                ['name' => 'requested_on', 'type' => 'date', 'default' => Format::todayString()],
                ['name' => 'received_on', 'type' => 'date'],
            ],
            Entity::FollowUps => [
                ['name' => 'followed_up_on', 'type' => 'date', 'required' => true, 'default' => Format::todayString()],
                ['name' => 'next_follow_up_on', 'type' => 'date'],
                ['name' => 'note', 'type' => 'textarea', 'required' => true, 'wide' => true],
            ],
            default => throw new InvalidArgumentException("No form for {$entity->value}."),
        });
    }

    private static function ref(string $name, string $model, bool $required = false, bool $live = false): array
    {
        return [
            'name' => $name, 'type' => 'select', 'required' => $required, 'live' => $live,
            'options' => fn (array $values, array $original): array => Options::catalog($model, $original[$name] ?? null),
        ];
    }

    private static function status(string $name, StatusScope $scope, bool $required): array
    {
        return [
            'name' => $name, 'type' => 'select', 'required' => $required,
            'default' => $required ? (Options::firstStatus($scope) ?? '') : '',
            'options' => fn (array $values, array $original): array => Options::statuses($scope, ($original[$name] ?? '') ?: null),
        ];
    }
}
