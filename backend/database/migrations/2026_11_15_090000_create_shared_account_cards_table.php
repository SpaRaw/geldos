<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-24: group cards, the card endings of a shared account, each with one member as holder. Text keeps leading zeros (KON-08).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('shared_account_cards', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_account_id')->constrained()->cascadeOnDelete();
            $table->char('digits', 4);
            $table->foreignId('holder_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['shared_account_id', 'digits']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_account_cards');
    }
};
