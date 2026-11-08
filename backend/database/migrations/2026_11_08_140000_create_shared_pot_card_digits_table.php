<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GEM-22: card endings of the real shared bank card. Text keeps leading zeros (KON-08).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('shared_pot_card_digits', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_pot_id')->constrained()->cascadeOnDelete();
            $table->char('digits', 4);

            $table->unique(['shared_pot_id', 'digits']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_pot_card_digits');
    }
};
