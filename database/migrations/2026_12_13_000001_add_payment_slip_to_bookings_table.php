<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // Payment slip the guest uploads when booking on the website. The receptionist approves it
            // (the booking becomes "confirmed" and the room is taken) or rejects it with a reason.
            $table->string('payment_slip_path')->nullable();
            $table->string('payment_slip_method', 20)->nullable();
            $table->string('payment_slip_reference', 100)->nullable();
            $table->timestamp('payment_slip_uploaded_at')->nullable();

            $table->foreignId('payment_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('payment_reviewed_at')->nullable();
            $table->string('payment_rejection_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_reviewed_by');
            $table->dropColumn([
                'payment_slip_path',
                'payment_slip_method',
                'payment_slip_reference',
                'payment_slip_uploaded_at',
                'payment_reviewed_at',
                'payment_rejection_reason',
            ]);
        });
    }
};
