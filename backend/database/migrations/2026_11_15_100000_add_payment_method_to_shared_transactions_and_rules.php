<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TRA-07: shared bookings carry a payment method. `card_digits` is a text snapshot of the card ending. Existing
 * bookings count as cash. Shared rules reuse the `payment_method` and `card_digits` columns of TRA-06 and add the
 * private account of the card, which the generator mirrors to while it stays active.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->string('payment_method', 20)->default('cash');
            $table->char('card_digits', 4)->nullable();
        });

        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->foreignId('card_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('card_account_id');
        });

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropColumn(['payment_method', 'card_digits']);
        });
    }
};
