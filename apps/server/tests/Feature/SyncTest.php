<?php

use App\Models\SyncChange;
use App\Models\SyncConflict;
use Illuminate\Support\Str;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Company;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Project;
use Wr\Core\Models\Role;
use Wr\Core\Models\Tax;
use Wr\Core\Sync\Entity;

beforeEach(function (): void {
    $this->company = Company::query()->where('name', 'Avalon')->firstOrFail();
    $this->user = account();
    $this->a = tokenFor($this->user);
    $this->b = tokenFor(account(DefaultRole::Admin));
    $this->invoiced = status(StatusScope::Payment, 'Invoiced');

    $this->projectData = [
        'company_id' => $this->company->id,
        'status_id' => status(StatusScope::Project, 'Estimate')->id,
        'description' => 'Windows',
        'start_date' => '2026-12-01',
    ];

    $this->project = function (array $values = []): Project {
        [$result] = push($this->a, mutation('projects', 'create', null, [...$this->projectData, ...$values]));
        expect($result['outcome'])->toBe('applied');

        return Project::query()->findOrFail($result['id']);
    };

    $this->invoiceData = fn (array $values = []): array => [
        'company_id' => $this->company->id,
        'payment_status_id' => $this->invoiced->id,
        'billing_date' => '2026-12-01',
        'items' => [['id' => (string) Str::uuid7(), 'unit_price' => 4000]],
        ...$values,
    ];

    $this->invoice = function (array $values = []): Invoice {
        [$result] = push($this->a, mutation('invoices', 'create', null, ($this->invoiceData)($values)));
        expect($result['outcome'])->toBe('applied', json_encode($result['errors']));

        return Invoice::query()->findOrFail($result['id']);
    };
});

it('downloads the seeded catalogs by cursor', function (): void {
    $first = $this->api($this->a, 'GET', 'sync/pull?limit=10')->assertOk()->json();
    $rest = $this->api($this->a, 'GET', "sync/pull?cursor={$first['cursor']}&scope={$first['scope']}")->assertOk()->json();
    $all = collect([...$first['changes'], ...$rest['changes']]);

    expect($first['has_more'])->toBeTrue()
        ->and($rest['has_more'])->toBeFalse()
        ->and($all->where('entity', 'statuses'))->toHaveCount(20)
        ->and($all->where('entity', 'roles')->pluck('record.key')->all())->toBe([DefaultRole::Standard->value])
        ->and($all->where('entity', 'role_user')->pluck('record.user_id')->unique()->values()->all())->toBe([$this->user->id]);

    $empty = $this->api($this->a, 'GET', "sync/pull?cursor={$rest['cursor']}&scope={$rest['scope']}")->json();
    expect($empty['changes'])->toBe([]);

    $project = ($this->project)();
    $next = $this->api($this->a, 'GET', "sync/pull?cursor={$rest['cursor']}&scope={$rest['scope']}")->json('changes');

    expect($next)->toHaveCount(1)
        ->and($next[0]['record']['id'])->toBe($project->id)
        ->and($next[0]['record']['start_date'])->toBe('2026-12-01')
        ->and($next[0]['record']['version'])->toBe(1);
});

it('resets the download when visibility changes', function (): void {
    $super = account(DefaultRole::SuperAdmin);
    $cursor = $this->api($this->a, 'GET', 'sync/pull')->json();

    $role = $this->api(tokenFor($super), 'POST', 'roles', ['name' => 'Lists', 'key' => 'lists', 'rank' => 3, 'permissions' => ['catalogs.view']])->json('data.id');
    $this->api(tokenFor($super), 'PATCH', "users/{$this->user->id}", ['role_ids' => [$role]])->assertOk();

    $token = tokenFor($this->user->fresh());
    $pull = $this->api($token, 'GET', "sync/pull?cursor={$cursor['cursor']}&scope={$cursor['scope']}&limit=1000")->json();
    $entities = collect($pull['changes'])->pluck('entity')->unique();

    expect($pull['reset'])->toBeTrue()
        ->and($entities)->toContain('companies')->not->toContain('projects')
        ->and(collect($pull['changes'])->where('entity', 'users')->pluck('record.id')->all())->toBe([$this->user->id]);
});

it('keeps device identifiers and assigns project numbers', function (): void {
    $one = ($this->project)();
    $two = ($this->project)();

    expect([$one->item_number, $two->item_number])->toBe([1, 2]);

    $item = (string) Str::uuid7();
    $tax = (string) Str::uuid7();
    $invoice = ($this->invoice)([
        'items' => [['id' => $item, 'project_id' => $one->id, 'unit_price' => 4000]],
        'taxes' => [['id' => $tax, 'tax_id' => Tax::query()->value('id')]],
    ]);

    expect($invoice->items->sole()->id)->toBe($item)
        ->and($invoice->taxes->sole()->id)->toBe($tax)
        ->and($invoice->total)->toBe(4355)
        ->and($invoice->version)->toBe(1);
});

it('orders creations before the records that reference them', function (): void {
    $project = mutation('projects', 'create', null, $this->projectData);
    $invoice = mutation('invoices', 'create', null, ($this->invoiceData)(['items' => [['project_id' => $project['id'], 'unit_price' => 100]]]));
    $cost = mutation('costs', 'create', null, ['invoice_id' => $invoice['id'], 'type' => 'employee', 'amount' => 50]);

    $results = collect(push($this->a, $cost, $invoice, $project));

    expect($results->pluck('entity')->all())->toBe(['projects', 'invoices', 'costs'])
        ->and($results->pluck('outcome')->unique()->all())->toBe(['applied']);
});

it('returns the previous result when a mutation is retried', function (): void {
    $create = mutation('projects', 'create', null, $this->projectData);

    [$first] = push($this->a, $create);
    [$again] = push($this->a, $create);
    [$stolen] = push($this->b, $create);

    expect($again)->toEqual($first)
        ->and($stolen['outcome'])->toBe('rejected')
        ->and(Project::query()->count())->toBe(1);
});

it('applies consecutive offline edits of the same record', function (): void {
    $create = mutation('projects', 'create', null, $this->projectData);
    $update = mutation('projects', 'update', $create['id'], ['description' => 'Changed']);

    $results = push($this->a, $create, $update);

    expect(array_column($results, 'outcome'))->toBe(['applied', 'applied'])
        ->and(Project::query()->sole()->description)->toBe('Changed');
});

it('merges changes to different fields', function (): void {
    $project = ($this->project)();

    push($this->a, mutation('projects', 'update', $project->id, ['description' => 'From A'], 1));
    [$result] = push($this->b, mutation('projects', 'update', $project->id, ['estimate_number' => 'E-1', 'end_date' => '2026-12-05'], 1));

    $project->refresh();
    expect($result['outcome'])->toBe('merged')
        ->and($project->description)->toBe('From A')
        ->and($project->estimate_number)->toBe('E-1')
        ->and($project->version)->toBe(3);
});

it('revalidates merged records', function (): void {
    $project = ($this->project)();

    push($this->a, mutation('projects', 'update', $project->id, ['start_date' => '2026-12-10'], 1));
    [$result] = push($this->b, mutation('projects', 'update', $project->id, ['end_date' => '2026-12-05'], 1));

    expect($result['outcome'])->toBe('rejected')
        ->and($result['errors'])->toHaveKey('end_date')
        ->and($project->refresh()->version)->toBe(2);
});

it('flags a conflict when the same field changes and accepts a resolution', function (): void {
    $project = ($this->project)();

    push($this->a, mutation('projects', 'update', $project->id, ['end_date' => '2026-12-10'], 1));
    [$result] = push($this->b, mutation('projects', 'update', $project->id, ['end_date' => '2026-12-15', 'description' => 'B'], 1));

    expect($result['outcome'])->toBe('conflict')
        ->and($result['conflict']['reason'])->toBe('same_field')
        ->and($result['conflict']['fields'])->toBe(['end_date'])
        ->and($project->refresh()->end_date->toDateString())->toBe('2026-12-10')
        ->and($project->description)->toBe('Windows');

    $this->api($this->a, 'GET', 'sync/conflicts')->assertJsonCount(0, 'data');
    $this->api($this->b, 'GET', 'sync/conflicts')->assertJsonCount(1, 'data');

    [$resolved] = push($this->b, mutation('projects', 'update', $project->id, ['end_date' => '2026-12-15'], $result['version'], [
        'resolves_conflict' => $result['conflict']['id'],
    ]));

    expect($resolved['outcome'])->toBe('applied')
        ->and(SyncConflict::query()->sole()->resolved_at)->not->toBeNull();
});

it('treats invoice amounts as one block', function (): void {
    $invoice = ($this->invoice)();

    push($this->a, mutation('invoices', 'update', $invoice->id, ['items' => [['id' => $invoice->items->first()->id, 'unit_price' => 5000]]], 1));
    expect($invoice->refresh()->version)->toBe(2);

    [$comment] = push($this->b, mutation('invoices', 'update', $invoice->id, ['comment' => 'ok'], 1));
    [$discount] = push($this->b, mutation('invoices', 'update', $invoice->id, ['discount' => 100], 1));

    expect($comment['outcome'])->toBe('merged')
        ->and($discount['outcome'])->toBe('conflict')
        ->and($discount['conflict']['reason'])->toBe('financial_block')
        ->and($invoice->refresh()->discount)->toBe(0);
});

it('accepts edits and deletions only with the current version', function (): void {
    $project = ($this->project)();
    push($this->a, mutation('projects', 'update', $project->id, ['description' => 'Edited'], 1));

    [$result] = push($this->b, mutation('projects', 'delete', $project->id, [], 1));

    expect($result['conflict']['reason'])->toBe('edited_elsewhere')
        ->and($project->refresh()->trashed())->toBeFalse();

    $this->api($this->b, 'DELETE', "sync/conflicts/{$result['conflict']['id']}")->assertNoContent();
    $this->api($this->b, 'GET', 'sync/conflicts')->assertJsonCount(0, 'data');
});

it('lets the user restore a record deleted elsewhere with its children', function (): void {
    $invoice = ($this->invoice)();
    push($this->a, mutation('costs', 'create', null, ['invoice_id' => $invoice->id, 'type' => 'operative', 'amount' => 100]));
    $base = $invoice->refresh()->version;

    [$deleted] = push($this->b, mutation('invoices', 'delete', $invoice->id, [], $base));
    expect($deleted['record']['deleted_at'])->not->toBeNull();

    [$result] = push($this->a, mutation('invoices', 'update', $invoice->id, ['comment' => 'Keep'], $base));
    expect($result['conflict']['reason'])->toBe('deleted_elsewhere');

    [$unlinked] = push($this->a, mutation('invoices', 'restore', $invoice->id, [], $result['version']));
    expect($unlinked['outcome'])->toBe('rejected');

    [$restored] = push($this->a, mutation('invoices', 'restore', $invoice->id, ['comment' => 'Keep'], $result['version'], [
        'resolves_conflict' => $result['conflict']['id'],
    ]));

    $invoice->refresh();
    expect($restored['outcome'])->toBe('applied', json_encode($restored['errors']))
        ->and($invoice->trashed())->toBeFalse()
        ->and($invoice->comment)->toBe('Keep')
        ->and($invoice->items)->toHaveCount(1)
        ->and($invoice->taxes)->toHaveCount(1)
        ->and($invoice->costs)->toHaveCount(1);
});

it('settles invoices paid offline and flags duplicate payments', function (): void {
    $delayed = status(StatusScope::Payment, 'Delayed');
    $create = mutation('invoices', 'create', null, ($this->invoiceData)([
        'payment_status_id' => status(StatusScope::Payment, 'Paid')->id,
        'status_before_paid_id' => $delayed->id,
    ]));
    $pay = mutation('payments', 'create', null, ['invoice_id' => $create['id'], 'paid_at' => '2026-12-10', 'amount' => 4355]);

    expect(array_column(push($this->a, $create, $pay), 'outcome'))->toBe(['applied', 'applied']);

    $invoice = Invoice::query()->with('paymentStatus')->findOrFail($create['id']);
    expect($invoice->paymentStatus->effect)->toBe(StatusEffect::Paid)
        ->and($invoice->status_before_paid_id)->toBe($delayed->id);

    [$duplicate] = push($this->b, mutation('payments', 'create', null, ['invoice_id' => $invoice->id, 'paid_at' => '2026-12-11', 'amount' => 4355]));
    expect($duplicate['conflict']['reason'])->toBe('overpayment');

    [$edited] = push($this->a, mutation('payments', 'update', $pay['id'], ['amount' => 1000], 1));
    expect($edited['outcome'])->toBe('applied')
        ->and($invoice->refresh()->payment_status_id)->toBe($delayed->id);
});

it('reports duplicate catalogs and invoice numbers as conflicts', function (): void {
    [$catalog] = push($this->b, mutation('companies', 'create', null, ['name' => ' avalon ', 'charges_tax' => false, 'tax_ids' => []]));

    expect($catalog['conflict']['reason'])->toBe('duplicate')
        ->and($catalog['conflict']['server_values']['record']['id'])->toBe($this->company->id);

    ($this->invoice)(['number' => '100']);
    [$invoice] = push($this->b, mutation('invoices', 'create', null, ($this->invoiceData)(['number' => '100'])));
    expect($invoice['conflict']['reason'])->toBe('duplicate');
});

it('merges company tax changes and deactivates catalogs in use', function (): void {
    $base = $this->company->version;
    push($this->b, mutation('companies', 'update', $this->company->id, ['tax_ids' => []], $base));

    expect($this->company->refresh()->version)->toBe($base + 1)
        ->and(SyncChange::query()->where(['record_id' => $this->company->id, 'version' => $base + 1])->sole()->fields)->toBe(['tax_ids']);

    [$retired] = push($this->b, mutation('companies', 'delete', $this->company->id, [], $base + 1));
    expect($retired['record']['is_active'])->toBeFalse()->and($retired['record']['deleted_at'])->toBeNull();
});

it('enforces permissions on every mutation', function (): void {
    $project = ($this->project)();

    [$delete, $catalog, $computed] = push(
        $this->a,
        mutation('projects', 'delete', $project->id, [], 1),
        mutation('payment_methods', 'create', null, ['name' => 'Zelle']),
        mutation('projects', 'update', $project->id, ['item_number' => 99], 1),
    );

    expect([$delete['outcome'], $catalog['outcome'], $computed['outcome']])->toBe(['rejected', 'rejected', 'rejected']);

    $this->api($this->a, 'POST', 'sync/push', ['mutations' => [mutation('users', 'update', $this->user->id, ['name' => 'X'], 1)]])
        ->assertUnprocessable();
    $this->api($this->a, 'POST', 'sync/push', ['mutations' => [mutation('invoice_items', 'create', null, ['unit_price' => 1])]])
        ->assertUnprocessable();
});

it('attributes follow-ups to the signed-in user', function (): void {
    $project = ($this->project)();
    [$result] = push($this->a, mutation('follow_ups', 'create', null, ['project_id' => $project->id, 'followed_up_on' => '2026-12-02', 'note' => 'Called']));

    expect($result['outcome'])->toBe('applied')
        ->and(FollowUp::query()->sole()->user_id)->toBe($this->user->id);
});

it('records every seeded row once', function (): void {
    expect(Role::query()->where('version', 0)->exists())->toBeFalse()
        ->and(Tax::query()->sole()->version)->toBe(1);
});

it('rejects malformed values without failing the batch', function (): void {
    $mutations = [];

    foreach (Entity::writable() as $entity) {
        $fields = array_fill_keys($entity->writableFields(), ['x' => ['y']]);
        $mutations[] = mutation($entity->value, 'create', null, $fields);
        $mutations[] = mutation($entity->value, 'create');
    }

    $mutations[] = mutation('invoices', 'create', null, ($this->invoiceData)(['items' => [1, null, 'a'], 'taxes' => [2, []]]));

    $outcomes = collect(push($this->b, ...$mutations))->pluck('outcome')->unique()->values()->all();

    expect($outcomes)->toBe(['rejected']);

    $invoice = ($this->invoice)();
    push($this->a, mutation('invoices', 'update', $invoice->id, ['comment' => 'x'], 1));
    $company = $this->company;
    push($this->b, mutation('companies', 'update', $company->id, ['contact' => 'x'], $company->version));

    $stale = push(
        $this->b,
        mutation('invoices', 'update', $invoice->id, ['items' => [['y']], 'taxes' => ['z']], 1),
        mutation('companies', 'update', $company->id, ['tax_ids' => [['y'], [1]]], $company->version),
    );

    expect(array_column($stale, 'outcome'))->toBe(['rejected', 'rejected']);
});
