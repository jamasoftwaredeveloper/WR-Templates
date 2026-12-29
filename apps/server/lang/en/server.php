<?php

return [
    'errors' => [
        'unauthenticated' => 'Your session is not valid. Sign in again.',
        'forbidden' => 'You do not have permission to do this.',
        'wrong_password' => 'The current password is incorrect.',
        'self_account' => 'You cannot deactivate or delete your own account.',
        'last_super_admin' => 'At least one active super admin is required.',
        'reserved_permission' => 'Only the super admin role can manage admins.',
        'mutation_reused' => 'This change identifier was already used.',
        'unknown_conflict' => 'The conflict does not exist or was already resolved.',
        'unknown_fields' => 'These fields cannot be edited: :fields.',
        'already_exists' => 'This record already exists.',
        'not_found' => 'This record does not exist.',
        'invalid_version' => 'The record version is not valid.',
        'cannot_restore' => 'This record cannot be restored.',
    ],
    'conflicts' => [
        'same_field' => 'Someone else changed the same fields.',
        'financial_block' => 'Someone else changed the amounts of this invoice.',
        'edited_elsewhere' => 'Someone else edited the record you deleted.',
        'deleted_elsewhere' => 'Someone else deleted the record you edited.',
        'duplicate' => 'A record with this value already exists.',
        'overpayment' => 'This invoice already received payments on another device.',
    ],
];
