<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            // Penilaian penumpang untuk driver: satu ulasan per perjalanan selesai.
            $table->unsignedTinyInteger('rating')->nullable()->after('price'); // 1..5
            $table->string('review', 500)->nullable()->after('rating');
            $table->timestamp('rated_at')->nullable()->after('completed_at');

            // Untuk menghitung rata-rata rating driver dengan cepat.
            $table->index(['driver_id', 'rating']);
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropIndex(['driver_id', 'rating']);
            $table->dropColumn(['rating', 'review', 'rated_at']);
        });
    }
};
