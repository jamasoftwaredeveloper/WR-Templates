<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Wr\Core\Client\Account;
use Wr\Core\Client\ApiClient;
use Wr\Core\Client\ClientState;
use Wr\Core\Client\LocalWriter;
use Wr\Core\Client\OutboxEntry;
use Wr\Core\Client\SessionStore;
use Wr\Core\Client\SyncClient;
use Wr\Core\Client\SyncIssue;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Company;
use Wr\Core\Models\Cost;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Project;
use Wr\Core\Models\ServiceType;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;
use Wr\Core\Sync\RecordSerializer;
use Wr\Core\Tests\FakeServer;

beforeEach(function (): void {
    $this->server = FakeServer::install();
    $this->writer = app(LocalWriter::class);
    $this->sync = app(SyncClient::class);
    $this->company = Company::query()->where('name', 'Avalon')->first();
});

function newProject(array $extra = []): Project
{
    return app(LocalWriter::class)->save(Entity::Projects, [
        'company_id' => test()->company->id,
        'status_id' => status(StatusScope::Project, 'Estimate')->id,
        'description' => 'Clean windows',
        ...$extra,
    ]);
}

function newInvoice(): Invoice
{
    return app(LocalWriter::class)->save(Entity::Invoices, [
        'company_id' => test()->company->id,
        'number' => '100',
        'payment_status_id' => status(StatusScope::Payment, 'Invoiced')->id,
        'billing_date' => '2026-12-01',
        'items' => [['description' => '15M', 'quantity' => 1000, 'unit_price' => 4000]],
    ]);
}

function conflictFor(FakeServer $server, array $mutation, array $record, string $reason = 'same_field'): array
{
    $id = (string) Str::uuid7();
    $conflict = [
        'id' => $id,
        'mutation_id' => $mutation['mutation_id'],
        'entity' => $mutation['entity'],
        'record_id' => $mutation['id'],
        'reason' => $reason,
        'message' => 'Conflict',
        'fields' => ['description'],
        'client_values' => ['operation' => $mutation['operation'], 'values' => $mutation['values']],
        'server_values' => ['entity' => $mutation['entity'], 'record' => $record, 'values' => $record],
        'created_at' => now()->toIso8601ZuluString(),
    ];
    $server->conflicts[$id] = $conflict;

    return ['mutation_id' => $mutation['mutation_id'], 'entity' => $mutation['entity'], 'id' => $mutation['id'],
        'outcome' => 'conflict', 'version' => $record['version'], 'record' => $record, 'errors' => null, 'conflict' => $conflict];
}

it('stores tokens encrypted', function (): void {
    $raw = DB::table('client_state')->where('key', 'session')->value('value');

    expect($raw)->not->toContain('access-')->not->toContain('refresh-')
        ->and(app(SessionStore::class)->tokens()['access_token'])->toStartWith('access-');
});

it('queues offline creations and folds later edits into them', function (): void {
    $project = newProject();
    $this->writer->save(Entity::Projects, ['description' => 'Changed'], $project->id);

    $entry = OutboxEntry::query()->sole();

    expect($entry->operation)->toBe(Operation::Create)
        ->and($entry->values['description'])->toBe('Changed')
        ->and($entry->record_id)->toBe($project->id);
});

it('forgets records created and deleted while offline', function (): void {
    $project = newProject();
    $this->writer->save(Entity::FollowUps, ['project_id' => $project->id, 'followed_up_on' => '2026-12-01', 'note' => 'Called']);
    $this->writer->remove(Entity::Projects, $project->id);

    expect(OutboxEntry::query()->count())->toBe(0);
});

it('only sends changed fields and keeps the server version', function (): void {
    $project = newProject();
    $this->sync->run();

    $this->writer->save(Entity::Projects, ['description' => 'One'], $project->id);
    $this->writer->save(Entity::Projects, ['estimate_number' => '55'], $project->id);

    $entry = OutboxEntry::query()->sole();

    expect($entry->base_version)->toBe(1)
        ->and($entry->values)->toBe(['description' => 'One', 'estimate_number' => '55'])
        ->and($entry->previous['description'])->toBe('Clean windows');
});

it('pushes and keeps the server result', function (): void {
    $project = newProject();

    expect($this->sync->run())->toBe('synced')
        ->and($this->sync->pending())->toBe(0)
        ->and($project->fresh()->version)->toBe(1)
        ->and(DB::table('sync_baselines')->count())->toBe(0);
});

it('sends invoices with their lines and taxes', function (): void {
    $invoice = newInvoice();
    $this->writer->save(Entity::Payments, ['invoice_id' => $invoice->id, 'paid_at' => '2026-12-05', 'amount' => 4355]);
    $this->writer->save(Entity::Invoices, ['comment' => 'ok'], $invoice->id);

    $entry = OutboxEntry::query()->where('entity', 'invoices')->sole();

    expect($invoice->fresh()->paymentStatus->effect)->toBe(StatusEffect::Paid)
        ->and($entry->values['items'][0]['id'])->toBe($invoice->items()->value('id'))
        ->and($entry->values['taxes'])->toHaveCount(1)
        ->and($entry->values['payment_status_id'])->toBe(status(StatusScope::Payment, 'Invoiced')->id)
        ->and($entry->values['comment'])->toBe('ok');
});

it('keeps work offline and retries with the same mutation', function (): void {
    $project = newProject();
    $this->server->offline = true;

    expect($this->sync->run())->toBe('offline');
    $first = OutboxEntry::query()->sole();
    expect($first->sent)->toBeTrue();

    $this->writer->save(Entity::Projects, ['description' => 'Later'], $project->id);
    expect(OutboxEntry::query()->count())->toBe(2);

    $this->server->offline = false;
    expect($this->sync->run())->toBe('synced')
        ->and($this->server->pushed[0]['mutation_id'])->toBe($first->mutation_id)
        ->and($this->server->pushed[1]['base_version'])->toBe(1);
});

it('reverts rejected creations', function (): void {
    $invoice = newInvoice();
    $this->writer->save(Entity::Costs, ['invoice_id' => $invoice->id, 'type' => 'employee', 'amount' => 100]);

    $this->server->respond = fn (array $m): array => [...$m, 'outcome' => 'rejected', 'version' => null, 'record' => null, 'errors' => ['number' => ['Nope']], 'conflict' => null];
    $this->sync->run();

    expect(Invoice::withTrashed()->count())->toBe(0)
        ->and(Cost::withTrashed()->count())->toBe(0)
        ->and(SyncIssue::query()->count())->toBe(2)
        ->and(SyncIssue::query()->first()->message)->toBe('Nope');
});

it('reverts a rejected deletion with its children', function (): void {
    $invoice = newInvoice();
    $this->writer->save(Entity::Costs, ['invoice_id' => $invoice->id, 'type' => 'employee', 'amount' => 100]);
    $this->sync->run();

    $this->writer->remove(Entity::Invoices, $invoice->id);
    $this->server->respond = fn (array $m): array => [...$m, 'outcome' => 'rejected', 'version' => 1, 'record' => null, 'errors' => ['id' => ['No']], 'conflict' => null];
    $this->sync->run();

    expect(Invoice::query()->count())->toBe(1)
        ->and($invoice->fresh()->items()->count())->toBe(1)
        ->and(Cost::query()->count())->toBe(1);
});

it('records conflicts and resolves them in favor of the user', function (): void {
    $project = newProject();
    $this->sync->run();
    $original = RecordSerializer::row($project->fresh());

    $this->writer->save(Entity::Projects, ['description' => 'Mine'], $project->id);
    $theirs = [...$original, 'description' => 'Theirs', 'version' => 2];
    $this->server->change(Entity::Projects, $theirs);
    $this->server->respond = fn (array $m): array => conflictFor($this->server, $m, $theirs);
    $this->sync->run();

    $issue = SyncIssue::query()->sole();
    expect($project->fresh()->description)->toBe('Theirs')
        ->and($issue->canKeepMine())->toBeTrue();

    $this->sync->keepMine($issue);
    $this->server->respond = null;
    $this->sync->run();

    $last = end($this->server->pushed);
    expect($last['resolves_conflict'])->toBe($issue->id)
        ->and($last['base_version'])->toBe(2)
        ->and($project->fresh()->description)->toBe('Mine')
        ->and(SyncIssue::query()->count())->toBe(0);
});

it('restores records deleted elsewhere', function (): void {
    $project = newProject();
    $this->sync->run();
    $original = RecordSerializer::row($project->fresh());

    $this->writer->save(Entity::Projects, ['description' => 'Mine'], $project->id);
    $deleted = [...$original, 'version' => 2, 'deleted_at' => now()->toIso8601ZuluString()];
    $this->server->change(Entity::Projects, $deleted);
    $this->server->respond = fn (array $m): array => conflictFor($this->server, $m, $deleted, 'deleted_elsewhere');
    $this->sync->run();

    expect(Project::query()->find($project->id))->toBeNull();

    $this->sync->keepMine(SyncIssue::query()->sole());
    expect(OutboxEntry::query()->sole()->operation)->toBe(Operation::Restore)
        ->and($project->fresh()->description)->toBe('Mine');
});

it('dismisses conflicts', function (): void {
    $project = newProject();
    $this->sync->run();
    $record = [...RecordSerializer::row($project->fresh()), 'version' => 2];
    $this->writer->remove(Entity::Projects, $project->id);
    $this->server->respond = fn (array $m): array => conflictFor($this->server, $m, $record, 'edited_elsewhere');
    $this->server->change(Entity::Projects, $record);
    $this->sync->run();

    expect(Project::query()->whereKey($project->id)->exists())->toBeTrue();
    $this->sync->keepServer(SyncIssue::query()->sole());
    expect($this->server->conflicts)->toBe([]);
});

it('replays edits made while syncing', function (): void {
    $project = newProject();
    $this->sync->run();
    $this->writer->save(Entity::Projects, ['description' => 'A'], $project->id);

    $record = RecordSerializer::row($project->fresh());
    $this->server->change(Entity::Projects, [...$record, 'description' => 'A', 'version' => 2]);
    $this->server->beforePull = fn () => $this->writer->save(Entity::Projects, ['estimate_number' => 'during'], $project->id);
    $this->server->respond = fn (array $m): array => [...$m, 'outcome' => 'applied', 'version' => 2, 'record' => null, 'errors' => null, 'conflict' => null];

    $this->sync->run();

    expect($project->fresh()->estimate_number)->toBe('during')
        ->and($project->fresh()->version)->toBe(2)
        ->and(OutboxEntry::query()->sole()->values)->toBe(['estimate_number' => 'during']);
});

it('applies pulled rows in dependency order', function (): void {
    $companyId = (string) Str::uuid7();
    $company = [...RecordSerializer::row($this->company), 'id' => $companyId, 'name' => 'New Co', 'normalized_name' => 'new co'];

    $this->server->change(Entity::Projects, [
        'id' => (string) Str::uuid7(), 'item_number' => 7, 'company_id' => $companyId, 'building_id' => null,
        'project_type_id' => null, 'service_type_id' => null, 'status_id' => status(StatusScope::Project, 'Estimate')->id,
        'description' => 'Remote', 'estimate_number' => null, 'start_date' => '2026-01-02', 'end_date' => null,
        'is_tax_exempt' => false,
        'version' => 1, 'created_at' => '2026-01-02T10:00:00Z', 'updated_at' => '2026-01-02T10:00:00Z', 'deleted_at' => null,
    ]);
    $this->server->change(Entity::Companies, $company);
    $this->sync->run();

    $project = Project::query()->sole();
    expect($project->company->name)->toBe('New Co')
        ->and($project->start_date->format('Y-m-d'))->toBe('2026-01-02')
        ->and($project->company->charges_tax)->toBeTrue();
});

it('replaces local data on reset', function (): void {
    $rows = collect([Entity::Roles, Entity::RolePermissions, Entity::Users, Entity::RoleUser])->flatMap(
        fn (Entity $e) => $e->model()::all()->map(fn ($m) => ['entity' => $e->value, 'record' => RecordSerializer::row($m)]),
    )->all();
    $this->server->changes = $rows;
    $this->server->reset = true;
    $this->sync->run();

    expect(Company::query()->count())->toBe(0)
        ->and(DB::table('users')->count())->toBe(1);
});

it('deactivates catalogs in use', function (): void {
    $service = ServiceType::query()->first();
    newProject(['service_type_id' => $service->id]);

    expect($this->writer->remove(Entity::ServiceTypes, $service->id))->toBe(RetirementOutcome::Deactivated)
        ->and(OutboxEntry::query()->where('entity', 'service_types')->sole()->operation)->toBe(Operation::Delete);
});

it('sets the follow-up author locally', function (): void {
    $project = newProject();
    $followUp = $this->writer->save(Entity::FollowUps, ['project_id' => $project->id, 'followed_up_on' => '2026-12-01', 'note' => 'Hi']);

    expect(FollowUp::query()->find($followUp->id)->user_id)->toBe($this->server->user->id)
        ->and(OutboxEntry::query()->where('entity', 'follow_ups')->sole()->values)->not->toHaveKey('user_id');
});

it('enforces permissions on the device', function (): void {
    $profile = $this->server->profile();
    $profile['permissions'] = array_column(DefaultRole::Standard->permissions(), 'value');
    app(SessionStore::class)->storeProfile($profile);

    $project = newProject();

    expect(fn () => $this->writer->save(Entity::ServiceTypes, ['name' => 'X']))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->writer->remove(Entity::Projects, $project->id))->toThrow(AuthorizationException::class);
});

it('renews expired access tokens', function (): void {
    $tokens = [...$this->server->tokens(), 'access_expires_at' => now()->subMinute()->toIso8601ZuluString()];
    app(SessionStore::class)->store($tokens);

    app(ApiClient::class)->get('auth/me');

    expect($this->server->refreshes)->toBe(1)
        ->and(app(SessionStore::class)->tokens()['access_token'])->not->toBe($tokens['access_token']);
});

it('protects unsent work on sign out', function (): void {
    newProject();
    $account = app(Account::class);

    expect(fn () => $account->signOut())->toThrow(ValidationException::class);

    $account->signOut(true);
    expect(app(SessionStore::class)->active())->toBeFalse()
        ->and(OutboxEntry::query()->count())->toBe(0)
        ->and(Company::query()->count())->toBe(0);
});

it('signs in and requires https for remote servers', function (): void {
    expect(fn () => ApiClient::normalizeUrl('http://example.com'))->toThrow(ValidationException::class)
        ->and(fn () => ApiClient::normalizeUrl('file:///etc/passwd'))->toThrow(ValidationException::class)
        ->and(ApiClient::normalizeUrl('http://127.0.0.1:8000/api/v1/'))->toBe('http://127.0.0.1:8000');

    app(SessionStore::class)->expire();
    app(Account::class)->signIn('tester@wr.test', 'secret', 'https://wr.test');

    expect(app(SessionStore::class)->active())->toBeTrue()
        ->and(Company::query()->count())->toBeGreaterThan(0)
        ->and(app(ClientState::class)->locale())->toBe('en');
});
