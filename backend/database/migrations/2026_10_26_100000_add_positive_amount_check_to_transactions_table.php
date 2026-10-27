<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite cannot add a CHECK to an existing table: triggers enforce the same rule.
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

            return;
        }

        DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_amount_cents_positive CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_amount_cents_positive_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_amount_cents_positive_update');

            return;
        }

        DB::statement('ALTER TABLE transactions DROP CHECK transactions_amount_cents_positive');
    }
};
