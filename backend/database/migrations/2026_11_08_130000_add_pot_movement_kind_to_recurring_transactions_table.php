<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-18, TRA-05: a rule with `pot_movement_kind` books contributions or payouts. It has no category and no split.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->string('pot_movement_kind', 16)->nullable()->after('paid_from_pot');
            $table->foreignId('category_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropColumn('pot_movement_kind');
        });
    }
};
