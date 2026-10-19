<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('username', 30)->nullable()->after('id');
        });

        $placeholderUsername = match (DB::getDriverName()) {
            'mysql', 'mariadb' => "concat('user_', id)",
            default => "'user_' || id",
        };
        DB::table('users')->update(['username' => DB::raw($placeholderUsername)]);

        Schema::table('users', static function (Blueprint $table): void {
            $table->string('username', 30)->nullable(false)->unique()->change();
            $table->dropColumn('name');
        });
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('name')->nullable()->after('id');
        });

        DB::table('users')->update(['name' => DB::raw('username')]);

        Schema::table('users', static function (Blueprint $table): void {
            $table->string('name')->nullable(false)->change();
            $table->dropUnique(['username']);
        });

        Schema::table('users', static function (Blueprint $table): void {
            $table->dropColumn('username');
        });
    }
};
