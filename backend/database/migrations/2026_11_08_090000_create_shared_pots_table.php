<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shared_pots', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shared_account_id')->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('opening_balance_cents')->default(0);
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_pots');
    }
};
