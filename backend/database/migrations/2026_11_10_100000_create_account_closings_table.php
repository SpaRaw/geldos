<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('account_closings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->bigInteger('balance_cents');
            $table->timestamp('created_at')->nullable();

            $table->unique(['account_id', 'period']);
        });

        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('account_closing_id')->nullable()->after('is_refund')
                ->constrained('account_closings')->nullOnDelete();
            $table->foreignId('counter_account_closing_id')->nullable()->after('account_closing_id')
                ->constrained('account_closings')->nullOnDelete();
        });

        $this->restoreSqliteAmountTriggers();
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['account_closing_id']);
            $table->dropForeign(['counter_account_closing_id']);
            $table->dropColumn(['account_closing_id', 'counter_account_closing_id']);
        });

        Schema::dropIfExists('account_closings');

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
