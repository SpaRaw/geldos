<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('two_factor_method', 10)->nullable()->after('friend_token');
            // Holds the encrypted TOTP secret (the ciphertext is longer than the secret).
            $table->text('two_factor_secret')->nullable()->after('two_factor_method');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            // Last accepted TOTP time step: a code works only once.
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->dropColumn([
                'two_factor_method',
                'two_factor_secret',
                'two_factor_confirmed_at',
                'two_factor_last_step',
            ]);
        });
    }
};
