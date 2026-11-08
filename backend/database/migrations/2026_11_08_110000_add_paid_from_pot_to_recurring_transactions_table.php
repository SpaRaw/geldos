<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-17, TRA-05: a recurring rule the shared pot pays has `paid_from_pot` true and `paid_by` null.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->boolean('paid_from_pot')->default(false)->after('paid_by');
        });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropColumn('paid_from_pot');
        });
    }
};
