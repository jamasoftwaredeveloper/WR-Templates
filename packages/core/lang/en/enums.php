<?php

return [
    'status_scope' => [
        'project' => 'Project', 'payment' => 'Payment', 'po' => 'Purchase order', 'certificate' => 'Certificate',
    ],
    'status_effect' => [
        'paid' => 'Paid', 'finished' => 'Finished', 'canceled' => 'Canceled',
        'in_progress' => 'In progress', 'not_applicable' => 'Not applicable', 'none' => 'None',
    ],
    'cost_type' => ['employee' => 'Employee payment', 'operative' => 'Operative cost'],
    'alert_kind' => [
        'payment_delay' => 'Payment delay',
        'certificate_pending' => 'Pending certificate',
        'finished_without_invoice' => 'Finished project without invoice number',
        'negative_profit' => 'Negative net income',
    ],
    'alert_severity' => ['warning' => 'Warning', 'critical' => 'Critical'],
    'profit_sign' => ['positive' => 'Positive', 'negative' => 'Negative'],
    'permission' => [
        'dashboard_view' => 'View dashboard',
        'operations_view' => 'View projects and invoices',
        'operations_edit' => 'Create and edit projects and invoices',
        'operations_delete' => 'Delete projects and invoices',
        'catalogs_view' => 'View catalogs',
        'catalogs_manage' => 'Manage catalogs',
        'exports_run' => 'Export',
        'users_manage' => 'Manage users',
        'admins_manage' => 'Manage administrators',
        'roles_manage' => 'Manage roles',
    ],
    'default_role' => ['super_admin' => 'Super admin', 'admin' => 'Admin', 'standard' => 'Standard'],
    'retirement_outcome' => ['deactivated' => 'Deactivated', 'deleted' => 'Deleted'],
];
