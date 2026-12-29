<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

use Illuminate\Database\Eloquent\Model;
use Wr\Core\Enums\Permission;
use Wr\Core\Models;

/** Synchronizable tables, declared in dependency order. */
enum Entity: string
{
    case Roles = 'roles';
    case RolePermissions = 'role_permissions';
    case Users = 'users';
    case RoleUser = 'role_user';
    case Taxes = 'taxes';
    case Companies = 'companies';
    case CompanyTaxes = 'company_taxes';
    case Buildings = 'buildings';
    case BuildingAliases = 'building_aliases';
    case ProjectTypes = 'project_types';
    case ServiceTypes = 'service_types';
    case PaymentMethods = 'payment_methods';
    case Statuses = 'statuses';
    case AlertRules = 'alert_rules';
    case Projects = 'projects';
    case SheetRows = 'sheet_rows';
    case Invoices = 'invoices';
    case InvoiceItems = 'invoice_items';
    case InvoiceTaxes = 'invoice_taxes';
    case Costs = 'costs';
    case Payments = 'payments';
    case ExemptionCertificates = 'exemption_certificates';
    case FollowUps = 'follow_ups';

    /** Invoice fields that are resolved together as one block. */
    public const FINANCIAL_FIELDS = ['company_id', 'charges_tax', 'is_tax_exempt', 'discount', 'items', 'taxes'];

    public const FINANCIAL_BLOCK = 'financial';

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Roles => Models\Role::class,
            self::RolePermissions => Models\RolePermission::class,
            self::Users => Models\User::class,
            self::RoleUser => Models\RoleUser::class,
            self::Taxes => Models\Tax::class,
            self::Companies => Models\Company::class,
            self::CompanyTaxes => Models\CompanyTax::class,
            self::Buildings => Models\Building::class,
            self::BuildingAliases => Models\BuildingAlias::class,
            self::ProjectTypes => Models\ProjectType::class,
            self::ServiceTypes => Models\ServiceType::class,
            self::PaymentMethods => Models\PaymentMethod::class,
            self::Statuses => Models\Status::class,
            self::AlertRules => Models\AlertRule::class,
            self::Projects => Models\Project::class,
            self::SheetRows => Models\SheetRow::class,
            self::Invoices => Models\Invoice::class,
            self::InvoiceItems => Models\InvoiceItem::class,
            self::InvoiceTaxes => Models\InvoiceTax::class,
            self::Costs => Models\Cost::class,
            self::Payments => Models\Payment::class,
            self::ExemptionCertificates => Models\ExemptionCertificate::class,
            self::FollowUps => Models\FollowUp::class,
        };
    }

    public function group(): EntityGroup
    {
        return match ($this) {
            self::Roles, self::RolePermissions, self::Users, self::RoleUser => EntityGroup::Access,
            self::Taxes, self::Companies, self::CompanyTaxes, self::Buildings, self::BuildingAliases,
            self::ProjectTypes, self::ServiceTypes, self::PaymentMethods, self::Statuses, self::AlertRules => EntityGroup::Catalog,
            default => EntityGroup::Operation,
        };
    }

    /** Child rows that travel inside their parent's mutation. */
    public function parent(): ?self
    {
        return match ($this) {
            self::RolePermissions => self::Roles,
            self::RoleUser => self::Users,
            self::CompanyTaxes => self::Companies,
            self::InvoiceItems, self::InvoiceTaxes => self::Invoices,
            default => null,
        };
    }

    public function parentKey(): ?string
    {
        return $this->parent() ? $this->parent()->singular().'_id' : null;
    }

    /** Parent field that absorbs changes made to this child row. */
    public function parentField(): ?string
    {
        return match ($this) {
            self::RolePermissions => 'permissions',
            self::RoleUser => 'role_ids',
            self::CompanyTaxes => 'tax_ids',
            self::InvoiceItems, self::InvoiceTaxes => self::FINANCIAL_BLOCK,
            default => null,
        };
    }

    public function isWritable(): bool
    {
        return $this->group() !== EntityGroup::Access && $this->parent() === null;
    }

    public function permissionFor(Operation $operation): Permission
    {
        if ($this->group() === EntityGroup::Catalog) {
            return Permission::CatalogsManage;
        }

        return $operation === Operation::Delete ? Permission::OperationsDelete : Permission::OperationsEdit;
    }

    /** @return list<string> Fields a client may send in a mutation. */
    public function writableFields(): array
    {
        $model = new ($this->model());
        $fields = $model->getFillable();

        return match ($this) {
            self::Companies => [...$fields, 'tax_ids'],
            self::Invoices => [...$fields, 'items', 'taxes', 'status_before_paid_id'],
            self::FollowUps => array_values(array_diff($fields, ['user_id'])),
            default => $fields,
        };
    }

    /** Unit used to detect conflicts for a field. */
    public function conflictUnit(string $field): string
    {
        if ($this !== self::Invoices) {
            return $field;
        }

        return match (true) {
            in_array($field, [...self::FINANCIAL_FIELDS, 'subtotal', 'tax_total', 'total'], true) => self::FINANCIAL_BLOCK,
            $field === 'status_before_paid_id' => 'payment_status_id',
            default => $field,
        };
    }

    public function order(): int
    {
        static $order;

        $order ??= array_flip(array_column(self::cases(), 'value'));

        return $order[$this->value];
    }

    /** @return list<self> */
    public static function writable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $entity): bool => $entity->isWritable()));
    }

    private function singular(): string
    {
        return match ($this) {
            self::Roles => 'role',
            self::Companies => 'company',
            self::Users => 'user',
            default => 'invoice',
        };
    }
}
