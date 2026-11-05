<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('settlement_payment_id')->nullable()->after('shared_transaction_id')
                ->constrained()->cascadeOnDelete();
            $table->boolean('is_refund')->default(false)->after('settlement_payment_id');
            $table->unique(['settlement_payment_id', 'type']);
        });

        $this->restoreSqliteAmountTriggers();
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['settlement_payment_id']);
            $table->dropUnique(['settlement_payment_id', 'type']);
            $table->dropColumn(['settlement_payment_id', 'is_refund']);
        });

        $this->restoreSqliteAmountTriggers();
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
