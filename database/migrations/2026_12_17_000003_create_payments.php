<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembayaran: saldo OjekinPay, riwayat transaksi saldo, isi saldo (Midtrans / demo),
 * dan kolom pembayaran di pesanan (metode, komisi, pendapatan driver).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Bisa minus untuk driver (komisi pesanan tunai yang belum disetor).
            $table->bigInteger('balance')->default(0)->after('cancel_fee_due');
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->string('payment_method', 10)->default('cash')->after('extra_fee');
            $table->unsignedInteger('commission')->default(0)->after('payment_method');
            $table->unsignedInteger('driver_earning')->default(0)->after('commission');
            $table->timestamp('paid_at')->nullable()->after('driver_earning');
        });

        Schema::create('topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('order_id', 50)->unique();
            $table->unsignedInteger('amount');
            $table->string('method', 10);                 // midtrans | demo
            $table->string('status', 10)->default('pending'); // pending | paid | failed
            $table->string('payment_type', 30)->nullable(); // qris, gopay, bank_transfer, ...
            $table->string('snap_token', 100)->nullable();
            $table->text('redirect_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topup_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);         // topup, ride_payment, refund, ride_income, commission
            $table->bigInteger('amount');       // + masuk, - keluar
            $table->bigInteger('balance_after');
            $table->string('description');
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('topups');
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'commission', 'driver_earning', 'paid_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('balance');
        });
    }
};
