<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropUnique(['sheet', 'year']);
            $table->softDeletes();
            $table->index(['sheet', 'year']);
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropIndex(['sheet', 'year']);
            $table->dropSoftDeletes();
            $table->unique(['sheet', 'year']);
        });
    }
};
