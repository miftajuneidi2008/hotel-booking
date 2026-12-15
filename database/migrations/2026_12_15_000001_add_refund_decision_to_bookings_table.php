<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Staff decide on a refund request before any money moves: approve (with the amount) or reject (with a reason).
        // The payout itself is still recorded with the normal refund form, so the books stay in the payments table.
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('refund_decision', 10)->nullable();
            $table->decimal('refund_approved_amount', 12, 2)->nullable();
            $table->string('refund_decision_note', 255)->nullable();
            $table->foreignId('refund_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refund_decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_decided_by');
            $table->dropColumn(['refund_decision', 'refund_approved_amount', 'refund_decision_note', 'refund_decided_at']);
        });
    }
};
