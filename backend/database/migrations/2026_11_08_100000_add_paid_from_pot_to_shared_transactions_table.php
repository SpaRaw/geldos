<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-17: an entry the shared pot paid has `paid_from_pot` true and `paid_by` null. An open entry (GEM-10)
 * also has `paid_by` null but `paid_from_pot` false. Existing rows stay as they are.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->boolean('paid_from_pot')->default(false)->after('paid_by');
        });
    }

    public function down(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropColumn('paid_from_pot');
        });
    }
};
