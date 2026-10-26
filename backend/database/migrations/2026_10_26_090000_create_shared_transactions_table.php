<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shared_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('paid_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_cents');
            $table->date('booked_on');
            $table->string('description', 255)->nullable();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('split_mode', 20);
            $table->timestamps();

            $table->index(['shared_account_id', 'booked_on']);
        });

        Schema::create('shared_transaction_shares', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('share_cents');
            $table->unsignedBigInteger('input_value')->nullable();

            $table->unique(['shared_transaction_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_transaction_shares');
        Schema::dropIfExists('shared_transactions');
    }
};
