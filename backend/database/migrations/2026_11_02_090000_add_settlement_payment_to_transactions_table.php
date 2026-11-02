<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function down(): void
    {
        Schema::table('transactions', static function (Blueprint $table): void {
            $table->dropForeign(['settlement_payment_id']);
            $table->dropUnique(['settlement_payment_id', 'type']);
            $table->dropColumn(['settlement_payment_id', 'is_refund']);
        });
    }
};
