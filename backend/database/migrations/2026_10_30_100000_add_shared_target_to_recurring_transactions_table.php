<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->foreignId('account_id')->nullable()->change();
            $table->foreignId('shared_account_id')->nullable()->after('account_id')
                ->constrained()->cascadeOnDelete();
            $table->foreignId('paid_by')->nullable()->after('shared_account_id')
                ->constrained('users')->cascadeOnDelete();
            $table->string('split_mode', 20)->nullable()->after('paid_by');
            $table->json('split_participants')->nullable()->after('split_mode');
        });

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->foreignId('recurring_transaction_id')->nullable()->after('split_mode')
                ->constrained()->nullOnDelete();
            $table->unique(['recurring_transaction_id', 'booked_on']);
        });
    }

    public function down(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropForeign(['recurring_transaction_id']);
            $table->dropUnique(['recurring_transaction_id', 'booked_on']);
            $table->dropColumn('recurring_transaction_id');
        });

        DB::table('recurring_transactions')->whereNotNull('shared_account_id')->delete();

        Schema::table('recurring_transactions', static function (Blueprint $table): void {
            $table->dropForeign(['shared_account_id']);
            $table->dropForeign(['paid_by']);
            $table->dropColumn(['shared_account_id', 'paid_by', 'split_mode', 'split_participants']);
            $table->foreignId('account_id')->nullable(false)->change();
        });
    }
};
