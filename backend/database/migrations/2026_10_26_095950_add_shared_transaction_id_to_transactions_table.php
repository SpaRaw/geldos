<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->foreignId('shared_transaction_id')->nullable()->after('recurring_transaction_id')
                ->constrained()->cascadeOnDelete();
            $table->unique('shared_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['shared_transaction_id']);
            $table->dropUnique(['shared_transaction_id']);
            $table->dropColumn('shared_transaction_id');
        });
    }
};
