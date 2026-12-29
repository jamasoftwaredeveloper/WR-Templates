<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single row locked by every write so change ids follow commit order.
        Schema::create('sync_clock', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('sync_clock')->insert(['id' => 1]);

        Schema::create('sync_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('entity', 40);
            $table->uuid('record_id');
            $table->unsignedBigInteger('version');
            $table->string('action', 20);
            $table->json('fields');
            $table->json('cascaded')->nullable();
            $table->uuid('user_id')->nullable();
            $table->uuid('mutation_id')->nullable();
            $table->timestamp('created_at');
            $table->unique(['entity', 'record_id', 'version']);
        });

        Schema::create('sync_mutations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('entity', 40);
            $table->uuid('record_id');
            $table->char('fingerprint', 64);
            $table->string('outcome', 20);
            $table->json('result');
            $table->timestamp('created_at')->index();
        });

        Schema::create('sync_conflicts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('mutation_id')->index();
            $table->string('entity', 40);
            $table->uuid('record_id');
            $table->string('reason', 30);
            $table->json('fields');
            $table->json('client_values');
            $table->json('server_values')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        foreach (['sync_conflicts', 'sync_mutations', 'sync_changes', 'sync_clock'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
