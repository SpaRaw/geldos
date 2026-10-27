<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            // Hash of the pending 6-digit email code. Never the code itself.
            $table->string('two_factor_email_code_hash')->nullable()->after('two_factor_last_step');
            $table->timestamp('two_factor_email_code_expires_at')->nullable()->after('two_factor_email_code_hash');
            $table->unsignedTinyInteger('two_factor_email_code_attempts')->default(0)->after('two_factor_email_code_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->dropColumn([
                'two_factor_email_code_hash',
                'two_factor_email_code_expires_at',
                'two_factor_email_code_attempts',
            ]);
        });
    }
};
