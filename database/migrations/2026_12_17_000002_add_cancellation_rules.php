<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table) {
            $table->timestamp('pickup_eta_at')->nullable()->after('accepted_at');  // perkiraan driver tiba saat diterima
            $table->timestamp('arrived_at')->nullable()->after('pickup_eta_at');    // driver menekan "sudah sampai"
            $table->unsignedInteger('cancel_fee')->default(0)->after('cancel_reason'); // biaya karena pembatalan ini
            $table->unsignedInteger('extra_fee')->default(0)->after('price');          // biaya pembatalan sebelumnya yang ikut ditagih
        });

        Schema::table('users', function (Blueprint $table) {
            // Biaya pembatalan yang belum dibayar (ditagih di pesanan berikutnya)
            $table->unsignedInteger('cancel_fee_due')->default(0)->after('status_changed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('cancel_fee_due'));
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['pickup_eta_at', 'arrived_at', 'cancel_fee', 'extra_fee']));
    }
};
