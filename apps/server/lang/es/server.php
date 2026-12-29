<?php

return [
    'errors' => [
        'unauthenticated' => 'Tu sesión no es válida. Inicia sesión de nuevo.',
        'forbidden' => 'No tienes permiso para hacer esto.',
        'wrong_password' => 'La contraseña actual es incorrecta.',
        'self_account' => 'No puedes desactivar ni eliminar tu propia cuenta.',
        'last_super_admin' => 'Debe quedar al menos un super admin activo.',
        'reserved_permission' => 'Solo el rol super admin puede gestionar admins.',
        'mutation_reused' => 'El identificador de este cambio ya fue usado.',
        'unknown_conflict' => 'El conflicto no existe o ya fue resuelto.',
        'unknown_fields' => 'Estos campos no se pueden editar: :fields.',
        'already_exists' => 'Este registro ya existe.',
        'not_found' => 'Este registro no existe.',
        'invalid_version' => 'La versión del registro no es válida.',
        'cannot_restore' => 'Este registro no se puede restaurar.',
    ],
    'conflicts' => [
        'same_field' => 'Otra persona cambió los mismos campos.',
        'financial_block' => 'Otra persona cambió los montos de esta factura.',
        'edited_elsewhere' => 'Otra persona editó el registro que eliminaste.',
        'deleted_elsewhere' => 'Otra persona eliminó el registro que editaste.',
        'duplicate' => 'Ya existe un registro con este valor.',
        'overpayment' => 'Esta factura ya recibió pagos desde otro dispositivo.',
    ],
];
