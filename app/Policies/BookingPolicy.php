<?php

namespace App\Policies;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    /** A guest sees their own bookings; booking staff see all of them. */
    public function view(User $user, Booking $booking): bool
    {
        return $user->canManageBookings() || $booking->user_id === $user->id;
    }

    /** Only a confirmed booking, or one still waiting for payment approval, can be cancelled, by its owner or by booking staff. */
    public function cancel(User $user, Booking $booking): bool
    {
        return ($booking->isConfirmed() || $booking->isAwaitingApproval()) && $this->view($user, $booking);
    }

    /** The guest who booked may send a new payment slip while the booking waits for approval. */
    public function uploadPaymentSlip(User $user, Booking $booking): bool
    {
        return $booking->isAwaitingApproval() && $booking->user_id === $user->id;
    }

    /** The guest who booked may ask for a refund of what they paid on a cancelled booking, once. */
    public function requestRefund(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            && $booking->status === BookingStatus::Cancelled
            && $booking->refund_requested_at === null
            && $booking->hasMoneyToRefund();
    }
}
