<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KON-07, KON-08: card endings of a private account. CHAR keeps leading zeros. The same digits may sit on several
 * accounts, but only once per account.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('account_card_digits', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->char('digits', 4);

            $table->unique(['account_id', 'digits']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_card_digits');
    }
};
