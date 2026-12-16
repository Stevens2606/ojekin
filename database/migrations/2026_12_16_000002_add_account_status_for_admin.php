<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // active | pending (driver menunggu verifikasi) | suspended (diblokir admin)
            // Akun lama tetap "active" supaya tidak ada yang tiba-tiba terkunci.
            $table->string('status', 20)->default('active')->after('role');
            $table->string('status_reason', 255)->nullable()->after('status');
            $table->timestamp('status_changed_at')->nullable()->after('status_reason');
            $table->index(['role', 'status']);
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->string('cancelled_by', 20)->nullable()->after('status'); // passenger | admin
            $table->string('cancel_reason', 255)->nullable()->after('cancelled_by');
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['cancelled_by', 'cancel_reason', 'cancelled_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'status']);
            $table->dropColumn(['status', 'status_reason', 'status_changed_at']);
        });
    }
};
