<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TRA-07, GEM-25: bookings the shared account pays itself (`shared_transfer`, `group_card`) have no payer. `card_holder_id`
 * snapshots the holder of a group card, `card_group_name` the group name of a card of another group. The expense in the
 * group of a foreign card points to the booking that caused it (`source_shared_transaction_id`) and goes with it.
 * A rule keeps the group card it pays with.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->foreignId('card_holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('card_group_name')->nullable();
            $table->foreignId('source_shared_transaction_id')->nullable()->constrained('shared_transactions')->cascadeOnDelete();
        });

        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->foreignId('group_card_id')->nullable()->constrained('shared_account_cards')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('group_card_id');
        });

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_shared_transaction_id');
            $table->dropColumn('card_group_name');
            $table->dropConstrainedForeignId('card_holder_id');
        });
    }
};
