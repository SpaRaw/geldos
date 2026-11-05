<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-10, GEM-12: `paid_by` null means the payer is still open. `claimed_at` is set when a member claimed the entry,
 * which moves the edit rights from the creator to the claimer (GEM-13).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->foreignId('paid_by')->nullable()->change();
            $table->timestamp('claimed_at')->nullable()->after('paid_by');
        });
    }

    /**
     * Open entries fall back to the creator as payer. Their private mirror is not created on the way back.
     */
    public function down(): void
    {
        DB::table('shared_transactions')->whereNull('paid_by')->update(['paid_by' => DB::raw('created_by')]);

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropColumn('claimed_at');
            $table->foreignId('paid_by')->nullable(false)->change();
        });
    }
};
