<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TRA-06: private income and expense (and their rules) carry a payment method. `card_digits` is a text snapshot of the
 * card ending, not a foreign key, so it survives removing the card from the account. Existing bookings count as cash.
 * Transfers, pot movements and shared rules keep null.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->string('payment_method', 20)->nullable();
            $table->char('card_digits', 4)->nullable();
        });

        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->string('payment_method', 20)->nullable();
            $table->char('card_digits', 4)->nullable();
        });

        DB::table('transactions')
            ->whereIn('type', ['income', 'expense'])
            ->whereNull('shared_pot_movement_id')
            ->update(['payment_method' => 'cash']);

        DB::table('recurring_transactions')
            ->whereIn('type', ['income', 'expense'])
            ->whereNotNull('account_id')
            ->whereNull('pot_movement_kind')
            ->update(['payment_method' => 'cash']);
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropColumn(['payment_method', 'card_digits']);
        });

        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropColumn(['payment_method', 'card_digits']);
        });
    }
};
