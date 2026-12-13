<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Staff close a refund request when the guest never had a payment recorded (a slip that was never approved).
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('refund_resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('refund_resolved_at');
        });
    }
};
