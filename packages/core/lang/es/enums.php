<?php

return [
    'status_scope' => [
        'project' => 'Proyecto', 'payment' => 'Pago', 'po' => 'Orden de compra', 'certificate' => 'Certificado',
    ],
    'status_effect' => [
        'paid' => 'Pagado', 'finished' => 'Terminado', 'canceled' => 'Anulado',
        'in_progress' => 'En proceso', 'not_applicable' => 'No aplica', 'none' => 'Ninguno',
    ],
    'cost_type' => ['employee' => 'Pago a empleados', 'operative' => 'Costo operativo'],
    'alert_kind' => [
        'payment_delay' => 'Mora de pago',
        'certificate_pending' => 'Certificado pendiente',
        'finished_without_invoice' => 'Proyecto terminado sin número de factura',
        'negative_profit' => 'Utilidad negativa',
    ],
    'alert_severity' => ['warning' => 'Advertencia', 'critical' => 'Crítica'],
    'profit_sign' => ['positive' => 'Positiva', 'negative' => 'Negativa'],
    'permission' => [
        'dashboard_view' => 'Ver tablero',
        'operations_view' => 'Ver proyectos y facturas',
        'operations_edit' => 'Crear y editar proyectos y facturas',
        'operations_delete' => 'Eliminar proyectos y facturas',
        'catalogs_view' => 'Ver catálogos',
        'catalogs_manage' => 'Gestionar catálogos',
        'exports_run' => 'Exportar',
        'users_manage' => 'Gestionar usuarios',
        'admins_manage' => 'Gestionar administradores',
        'roles_manage' => 'Gestionar roles',
    ],
    'default_role' => ['super_admin' => 'Super admin', 'admin' => 'Admin', 'standard' => 'Estándar'],
    'retirement_outcome' => ['deactivated' => 'Desactivado', 'deleted' => 'Eliminado'],
];
