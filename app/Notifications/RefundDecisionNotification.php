<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/**
 * Tells the guest what happened to their refund request: approved, rejected (with the reason) or paid.
 */
class RefundDecisionNotification extends Notification
{
    /** @param  'approved'|'rejected'|'paid'  $outcome */
    public function __construct(private readonly Booking $booking, private readonly string $outcome) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $reference = $this->booking->reference;

        $message = match ($this->outcome) {
            'approved' => __('Your refund for booking :reference was approved: ETB :amount. The hotel will pay it back to you.', [
                'reference' => $reference,
                'amount' => number_format((float) $this->booking->refund_approved_amount, 2),
            ]),
            'rejected' => __('Your refund request for booking :reference was not approved: :reason', [
                'reference' => $reference,
                'reason' => $this->booking->refund_decision_note,
            ]),
            default => __('Your refund for booking :reference was paid.', ['reference' => $reference]),
        };

        return [
            'booking_id' => $this->booking->id,
            'reference' => $reference,
            'outcome' => $this->outcome,
            'message' => $message,
            'url' => route('my-bookings.show', $this->booking, false),
        ];
    }
}
