<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\PaymentSlipSubmittedNotification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * When a guest sends a payment slip, the people who can approve it (receptionist, manager and owner)
 * get a notification with a link to the booking. A failed notification never stops the booking.
 */
class PaymentSlipAlertService
{
    public function submitted(Booking $booking): void
    {
        foreach ($this->approvers() as $user) {
            try {
                $user->notify(new PaymentSlipSubmittedNotification($booking));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return Collection<int, User> */
    private function approvers(): Collection
    {
        return User::query()
            ->whereIn('role', [UserRole::Owner->value, UserRole::Manager->value, UserRole::Receptionist->value])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->get();
    }
}
