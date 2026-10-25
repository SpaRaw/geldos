<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50);

            // The key is lower-cased by the application. MySQL's default collations also fold accents
            // ("apfel" = "äpfel"), which would merge categories the user keeps apart.
            $normalized = $table->string('name_normalized', 50);

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $normalized->collation('utf8mb4_bin');
            }
            $normalized->unique();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
