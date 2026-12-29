<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Database\SyncColumns;

/*
| Public user data only. Credentials are added by the server application,
| which must replace Laravel's default users migration.
*/
return new class extends Migration
{
    public function up(): void
    {
        SyncColumns::catalog('users', function (Blueprint $table): void {
            $table->string('name');
            $table->string('email')->index();
            $table->string('locale', 5)->default('es');
        });

        SyncColumns::catalog('roles', function (Blueprint $table): void {
            SyncColumns::named($table);
            $table->string('key', 50)->index();
            $table->unsignedSmallInteger('rank')->default(10);
            $table->boolean('is_system')->default(false);
        });

        SyncColumns::create('role_permissions', function (Blueprint $table): void {
            SyncColumns::reference($table, 'role_id', 'roles');
            $table->string('permission', 50);
            $table->index(['role_id', 'permission']);
        });

        SyncColumns::create('role_user', function (Blueprint $table): void {
            SyncColumns::reference($table, 'role_id', 'roles');
            SyncColumns::reference($table, 'user_id', 'users');
            $table->index(['user_id', 'role_id']);
        });
    }

    public function down(): void
    {
        foreach (['role_user', 'role_permissions', 'roles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
