<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'expired', 'failed', 'paid', 'refunded'])->default('pending')->change();
        });
    }

    /**
     * Order "refunded" dikembalikan menjadi "failed" karena skema lama tidak mengenalnya.
     * Tanda refund tetap ada di tabel payments.
     */
    public function down(): void
    {
        DB::table('orders')->where('status', 'refunded')->update(['status' => 'failed']);

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'expired', 'failed', 'paid'])->default('pending')->change();
        });
    }
};
