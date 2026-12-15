<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/**
 * Tells the front desk that a guest asked for a refund and the request waits for a decision.
 */
class RefundRequestedNotification extends Notification
{
    public function __construct(private readonly Booking $booking) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'guest_name' => $this->booking->guest_name,
            'message' => __(':guest asked for a refund on booking :reference. Please approve or reject the request.', [
                'guest' => $this->booking->guest_name,
                'reference' => $this->booking->reference,
            ]),
            'url' => route('staff.refund-requests.index', [], false),
        ];
    }
}
