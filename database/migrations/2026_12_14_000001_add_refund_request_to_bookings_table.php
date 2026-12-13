<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A guest asks for money back on a cancelled booking. Staff pay it with the normal refund form.
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('refund_requested_at')->nullable();
            $table->string('refund_request_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['refund_requested_at', 'refund_request_reason']);
        });
    }
};
