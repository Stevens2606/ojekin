<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Penugasan driver otomatis: pesanan ditawarkan bergiliran mulai dari driver terdekat. */
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->boolean('open_to_all')->default(true);     // false selama masih ditawarkan bergiliran
            $table->foreignId('offered_driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('offer_expires_at')->nullable();
            $table->index(['status', 'open_to_all']);
        });

        // Driver yang sudah pernah ditawari, supaya tidak ditawari pesanan yang sama dua kali.
        Schema::create('ride_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['ride_id', 'driver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_offers');
        Schema::table('rides', function (Blueprint $table) {
            $table->dropIndex(['status', 'open_to_all']);
            $table->dropConstrainedForeignId('offered_driver_id');
            $table->dropColumn(['open_to_all', 'offer_expires_at']);
        });
    }
};
