<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-18: contributions and payouts between a member's private account and the shared pot. Each one has a private
 * row in `transactions`, linked through `shared_pot_movement_id` (VER-07).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('shared_pot_movements', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_pot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->bigInteger('amount_cents');
            $table->date('booked_on');
            $table->string('description')->nullable();
            $table->foreignId('recurring_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['shared_pot_id', 'booked_on']);
            $table->unique(['recurring_transaction_id', 'booked_on']);
        });

        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('shared_pot_movement_id')->nullable()->after('settlement_payment_id')
                ->unique()->constrained()->cascadeOnDelete();
        });

        $this->restoreSqliteAmountTriggers();
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['shared_pot_movement_id']);
            $table->dropUnique(['shared_pot_movement_id']);
            $table->dropColumn('shared_pot_movement_id');
        });

        $this->restoreSqliteAmountTriggers();
        Schema::dropIfExists('shared_pot_movements');
    }

    /** SQLite rebuilds the table on ALTER and drops its triggers: recreate the positive-amount guard. */
    private function restoreSqliteAmountTriggers(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS transactions_amount_cents_positive_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS transactions_amount_cents_positive_update');
        DB::unprepared(
            "CREATE TRIGGER transactions_amount_cents_positive_insert BEFORE INSERT ON transactions
            FOR EACH ROW WHEN NEW.amount_cents <= 0
            BEGIN SELECT RAISE(ABORT, 'transactions.amount_cents must be > 0'); END",
        );
        DB::unprepared(
            "CREATE TRIGGER transactions_amount_cents_positive_update BEFORE UPDATE OF amount_cents ON transactions
            FOR EACH ROW WHEN NEW.amount_cents <= 0
            BEGIN SELECT RAISE(ABORT, 'transactions.amount_cents must be > 0'); END",
        );
    }
};
