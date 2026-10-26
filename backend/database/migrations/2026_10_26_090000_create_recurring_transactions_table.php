<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recurring_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_cents');
            $table->string('description', 255)->nullable();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('interval', 20);
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'start_on']);
            $table->index(['start_on', 'end_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_transactions');
    }
};
