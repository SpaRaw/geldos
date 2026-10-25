<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('transactions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_cents');
            $table->date('booked_on');
            $table->string('description', 255)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('counter_account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['account_id', 'booked_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
