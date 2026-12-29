<?php

declare(strict_types=1);

namespace Wr\Core\Database;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Creates tables that carry the columns shared by every synchronizable record. */
final class SyncColumns
{
    public static function create(string $name, Closure $define): void
    {
        Schema::create($name, function (Blueprint $table) use ($define): void {
            $table->uuid('id')->primary();
            $define($table);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public static function catalog(string $name, Closure $define): void
    {
        self::create($name, function (Blueprint $table) use ($define): void {
            $define($table);
            $table->boolean('is_active')->default(true)->index();
        });
    }

    public static function named(Blueprint $table): void
    {
        $table->string('name');
        $table->string('normalized_name')->index();
    }

    public static function money(Blueprint $table, string $column): void
    {
        $table->bigInteger($column)->default(0);
    }

    public static function reference(Blueprint $table, string $column, string $referenced, bool $optional = false): void
    {
        $foreign = $table->foreignUuid($column);

        if ($optional) {
            $foreign->nullable();
        }

        $foreign->constrained($referenced)->restrictOnDelete();
    }
}
