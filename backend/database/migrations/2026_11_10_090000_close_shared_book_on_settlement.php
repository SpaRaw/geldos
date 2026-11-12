<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ABS-01: a settlement closes the shared book. `shared_transactions.settlement_id` null means the open book.
 * `settlement_members` freezes who belonged to the closed book.
 *
 * Backfill: per account the latest settlement takes every booking created at or before its own creation. Later
 * bookings stay open. Every existing settlement gets the current members as its snapshot.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->foreignId('settlement_id')->nullable()->after('shared_account_id')->constrained()->cascadeOnDelete();
            $table->index(['shared_account_id', 'settlement_id']);
        });

        Schema::create('settlement_members', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('settlement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->unique(['settlement_id', 'user_id']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_members');

        Schema::table('shared_transactions', static function (Blueprint $table): void {
            $table->dropForeign(['settlement_id']);
            $table->dropIndex(['shared_account_id', 'settlement_id']);
            $table->dropColumn('settlement_id');
        });
    }

    private function backfill(): void
    {
        $latest = DB::table('settlements')
            ->select('shared_account_id', DB::raw('MAX(id) as id'))
            ->groupBy('shared_account_id')
            ->pluck('id', 'shared_account_id');

        foreach ($latest as $sharedAccountId => $settlementId) {
            $closedAt = DB::table('settlements')->where('id', $settlementId)->value('created_at');

            DB::table('shared_transactions')
                ->where('shared_account_id', $sharedAccountId)
                ->where('created_at', '<=', $closedAt)
                ->update(['settlement_id' => $settlementId]);
        }

        DB::table('settlement_members')->insertUsing(
            ['settlement_id', 'user_id'],
            DB::table('settlements')
                ->join('shared_account_members', 'shared_account_members.shared_account_id', '=', 'settlements.shared_account_id')
                ->select('settlements.id', 'shared_account_members.user_id'),
        );
    }
};
