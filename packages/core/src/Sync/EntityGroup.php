<?php

declare(strict_types=1);

namespace Wr\Core\Sync;

enum EntityGroup: string
{
    case Access = 'access';
    case Catalog = 'catalog';
    case Operation = 'operation';
}
