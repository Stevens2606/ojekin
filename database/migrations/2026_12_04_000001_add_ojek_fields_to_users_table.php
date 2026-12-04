<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('passenger')->after('email'); // passenger | driver
            $table->string('phone', 20)->nullable()->after('role');
            $table->string('vehicle_plate', 20)->nullable()->after('phone');
            $table->boolean('is_online')->default(false)->after('vehicle_plate');
            $table->decimal('lat', 10, 7)->nullable()->after('is_online');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->timestamp('location_updated_at')->nullable()->after('lng');

            $table->index(['role', 'is_online']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_online']);
            $table->dropColumn(['role', 'phone', 'vehicle_plate', 'is_online', 'lat', 'lng', 'location_updated_at']);
        });
    }
};
