<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/**
 * Tells the front desk that a guest sent a payment slip and the booking waits for approval.
 */
class PaymentSlipSubmittedNotification extends Notification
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
        $this->booking->loadMissing('room.roomType');

        return [
            'booking_id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'guest_name' => $this->booking->guest_name,
            'message' => __('New payment slip from :guest for :room (:reference). Please check it and approve or reject it.', [
                'guest' => $this->booking->guest_name,
                'room' => $this->booking->room->roomType->name,
                'reference' => $this->booking->reference,
            ]),
            'url' => route('staff.bookings.show', $this->booking, false),
        ];
    }
}
