<?php

use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Status;
use Wr\Core\Tests\ClientTestCase;
use Wr\Core\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');
pest()->extend(ClientTestCase::class)->in('Client');

function status(StatusScope $scope, string $name): Status
{
    return Status::query()->within($scope)->where('name', $name)->firstOrFail();
}
