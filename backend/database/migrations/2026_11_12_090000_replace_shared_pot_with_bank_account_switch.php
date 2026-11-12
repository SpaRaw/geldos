<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-23: the Kasse (GEM-16 to GEM-22) is gone. Its data is deleted, no data migration. Each shared account gets the
 * switch `has_bank_account` (existing groups: off). Einzahlungen and Auszahlungen now hang on the account itself.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->deleteKasseData();

        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['shared_pot_movement_id']);
            $table->dropUnique(['shared_pot_movement_id']);
            $table->dropColumn('shared_pot_movement_id');
        });
        Schema::drop('shared_pot_movements');
        Schema::drop('shared_pot_card_digits');
        Schema::drop('shared_pots');

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropColumn('paid_from_pot');
        });
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropColumn('paid_from_pot');
        });
        Schema::table('shared_accounts', static function (Blueprint $table): void {
            $table->boolean('has_bank_account')->default(false)->after('settlement_mode');
        });

        Schema::create('shared_pot_movements', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->bigInteger('amount_cents');
            $table->date('booked_on');
            $table->string('description')->nullable();
            $table->foreignId('recurring_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['shared_account_id', 'booked_on']);
            $table->unique(['recurring_transaction_id', 'booked_on']);
        });
        $this->addMovementLinkToTransactions();
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['shared_pot_movement_id']);
            $table->dropUnique(['shared_pot_movement_id']);
            $table->dropColumn('shared_pot_movement_id');
        });
        Schema::drop('shared_pot_movements');

        Schema::table('shared_accounts', static function (Blueprint $table): void {
            $table->dropColumn('has_bank_account');
        });
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->boolean('paid_from_pot')->default(false)->after('paid_by');
        });
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->boolean('paid_from_pot')->default(false)->after('paid_by');
        });

        Schema::create('shared_pots', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_account_id')->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('opening_balance_cents')->default(0);
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
        Schema::create('shared_pot_card_digits', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_pot_id')->constrained()->cascadeOnDelete();
            $table->char('digits', 4);

            $table->unique(['shared_pot_id', 'digits']);
        });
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
        $this->addMovementLinkToTransactions();
    }

    /** Deletes rows only; the schema changes follow. Shares go with their shared transaction (cascade). */
    private function deleteKasseData(): void
    {
        $movementIds = DB::table('shared_pot_movements')->select('id');

        DB::table('transactions')->whereIn('shared_pot_movement_id', $movementIds)->delete();
        DB::table('shared_pot_movements')->delete();
        DB::table('shared_transaction_shares')
            ->whereIn('shared_transaction_id', DB::table('shared_transactions')->where('paid_from_pot', true)->select('id'))
            ->delete();
        DB::table('shared_transactions')->where('paid_from_pot', true)->delete();
        DB::table('recurring_transactions')
            ->where(static fn(Builder $rule): Builder => $rule->whereNotNull('pot_movement_kind')->orWhere('paid_from_pot', true))
            ->delete();
    }

    private function addMovementLinkToTransactions(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('shared_pot_movement_id')->nullable()->after('settlement_payment_id')
                ->unique()->constrained()->cascadeOnDelete();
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
