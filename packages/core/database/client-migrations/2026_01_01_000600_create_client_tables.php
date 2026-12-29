<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Tables that exist only on devices using the offline client. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_state', function (Blueprint $table): void {
            $table->string('key', 50)->primary();
            $table->text('value')->nullable();
        });

        Schema::create('sync_outbox', function (Blueprint $table): void {
            $table->id();
            $table->uuid('mutation_id')->unique();
            $table->string('entity', 40);
            $table->uuid('record_id');
            $table->string('operation', 10);
            $table->unsignedBigInteger('base_version')->default(0);
            $table->json('values');
            $table->json('previous')->nullable();
            $table->uuid('resolves_conflict')->nullable();
            // Once sent, a mutation is frozen so a retry keeps the same fingerprint.
            $table->boolean('sent')->default(false);
            $table->timestamps();
            $table->index(['entity', 'record_id']);
        });

        Schema::create('sync_baselines', function (Blueprint $table): void {
            $table->string('entity', 40);
            $table->uuid('record_id');
            // Server state of a row changed locally; null when the row was created here.
            $table->json('row')->nullable();
            $table->primary(['entity', 'record_id']);
        });

        Schema::create('sync_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('mutation_id');
            $table->string('kind', 10);
            $table->string('entity', 40);
            $table->uuid('record_id');
            $table->string('reason', 30)->nullable();
            $table->text('message')->nullable();
            $table->string('operation', 10);
            $table->json('fields')->nullable();
            $table->json('client_values')->nullable();
            $table->json('server_values')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('kind');
        });
    }

    public function down(): void
    {
        foreach (['sync_issues', 'sync_baselines', 'sync_outbox', 'client_state'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
