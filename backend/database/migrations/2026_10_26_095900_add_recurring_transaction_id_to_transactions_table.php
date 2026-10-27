<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('recurring_transaction_id')->nullable()->after('counter_account_id')
                ->constrained()->nullOnDelete();
            $table->unique(['recurring_transaction_id', 'booked_on']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['recurring_transaction_id']);
            $table->dropUnique(['recurring_transaction_id', 'booked_on']);
            $table->dropColumn('recurring_transaction_id');
        });
    }
};
