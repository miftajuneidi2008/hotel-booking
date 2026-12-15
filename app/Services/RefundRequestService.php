<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\RefundDecision;
use App\Enums\UserRole;
use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\RefundDecisionNotification;
use App\Notifications\RefundRequestedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The life of a guest's refund request: the guest asks, staff approve (with the amount) or reject (with a reason),
 * then staff pay it back with the normal refund form on the guest bill. Nobody is paid before a decision, every
 * decision keeps the name of the user and the time, and the guest is told at each step.
 *
 * Money itself is never moved here: refunds stay in PaymentService, with its own limit for large amounts.
 */
class RefundRequestService
{
    /**
     * The guest asks for money back on a cancelled booking. One request per booking.
     *
     * @throws BookingException
     */
    public function request(Booking $booking, string $reason): Booking
    {
        $fresh = DB::transaction(function () use ($booking, $reason): Booking {
            $fresh = $this->lock($booking);

            if ($fresh->status !== BookingStatus::Cancelled || ! $fresh->hasMoneyToRefund()) {
                throw new BookingException(__('There is nothing to refund on this booking.'));
            }

            if ($fresh->refund_requested_at !== null) {
                throw new BookingException(__('A refund was already requested for this booking.'));
            }

            $fresh->update([
                'refund_requested_at' => now(),
                'refund_request_reason' => $reason,
            ]);

            return $fresh;
        });

        $this->tell($this->deskStaff(), new RefundRequestedNotification($fresh));

        return $fresh;
    }

    /**
     * Approve the request for an amount (the whole payment or less, for example when the hotel keeps a cancellation fee).
     * More than the owner's refund limit needs a manager or the owner, the same rule as paying it out.
     *
     * @throws BookingException
     */
    public function approve(Booking $booking, float|int|string $amount, ?string $note, User $by): Booking
    {
        $fresh = DB::transaction(function () use ($booking, $amount, $note, $by): Booking {
            $fresh = $this->lock($booking);

            $this->mustBeAwaitingDecision($fresh);

            $amount = round((float) $amount, 2);
            $most = $fresh->refundableAmount();

            if ($amount <= 0) {
                throw new BookingException(__('The amount must be more than zero.'));
            }

            if ($amount > $most + 0.004) {
                throw new BookingException(__('The refund (ETB :amount) is more than the guest paid (ETB :paid).', [
                    'amount' => number_format($amount, 2),
                    'paid' => number_format($most, 2),
                ]));
            }

            $limit = config('payments.refund_approval_amount');

            if ($limit !== null && $amount > (float) $limit && ! $by->canApproveCheckout()) {
                throw new BookingException(__('A refund of more than ETB :limit needs a manager or the owner.', ['limit' => number_format((float) $limit, 2)]));
            }

            $fresh->update([
                'refund_decision' => RefundDecision::Approved,
                'refund_approved_amount' => $amount,
                'refund_decision_note' => $this->clean($note),
                'refund_decided_by' => $by->id,
                'refund_decided_at' => now(),
            ]);

            return $fresh;
        });

        $this->tell(collect([$fresh->user]), new RefundDecisionNotification($fresh, 'approved'));

        return $fresh;
    }

    /**
     * Say no, with a reason the guest can read.
     *
     * @throws BookingException
     */
    public function reject(Booking $booking, string $reason, User $by): Booking
    {
        $fresh = DB::transaction(function () use ($booking, $reason, $by): Booking {
            $fresh = $this->lock($booking);

            $this->mustBeAwaitingDecision($fresh);

            $reason = trim($reason);

            if ($reason === '') {
                throw new BookingException(__('Enter the reason for rejecting the request.'));
            }

            $fresh->update([
                'refund_decision' => RefundDecision::Rejected,
                'refund_approved_amount' => null,
                'refund_decision_note' => $reason,
                'refund_decided_by' => $by->id,
                'refund_decided_at' => now(),
            ]);

            return $fresh;
        });

        $this->tell(collect([$fresh->user]), new RefundDecisionNotification($fresh, 'rejected'));

        return $fresh;
    }

    /**
     * An approved refund that has nothing on the bill (the guest's payment slip was never approved) is paid back
     * outside the system. Staff close the request when it is done. A refund with money on the bill is closed by
     * recording it on the bill instead.
     *
     * @throws BookingException
     */
    public function markPaidOut(Booking $booking, User $by): Booking
    {
        $fresh = DB::transaction(function () use ($booking): Booking {
            $fresh = $this->lock($booking);

            if ($fresh->refundRequestState() !== 'approved') {
                throw new BookingException(__('Approve the refund request first.'));
            }

            if ($fresh->amountPaid() > 0) {
                throw new BookingException(__('There is money on the bill. Record the refund on the bill instead.'));
            }

            $fresh->update(['refund_resolved_at' => now()]);

            return $fresh;
        });

        $this->tell(collect([$fresh->user]), new RefundDecisionNotification($fresh, 'paid'));

        return $fresh;
    }

    /** Tell the guest once, when recording a refund on the bill has settled an approved request. */
    public function notifyIfSettled(Booking $booking, bool $wasOpen): void
    {
        $booking = $booking->fresh();

        if ($booking !== null && $wasOpen && $booking->refundRequestState() === 'paid') {
            $this->tell(collect([$booking->user]), new RefundDecisionNotification($booking, 'paid'));
        }
    }

    /** How many requests wait for a decision (the badge in the staff menu). */
    public function awaitingDecisionCount(): int
    {
        return Booking::query()
            ->whereNotNull('refund_requested_at')
            ->whereNull('refund_decision')
            ->whereNull('refund_resolved_at')
            ->get()
            ->filter(fn (Booking $booking): bool => $booking->hasPendingRefundRequest())
            ->count();
    }

    /**
     * Every booking that has a refund request, newest first, split by where it stands.
     *
     * @return array{requested: Collection<int, Booking>, approved: Collection<int, Booking>, closed: Collection<int, Booking>}
     */
    public function queue(): array
    {
        $all = Booking::query()
            ->whereNotNull('refund_requested_at')
            ->with(['room.roomType', 'user', 'refundDecider'])
            ->latest('refund_requested_at')
            ->limit(300)
            ->get()
            ->groupBy(fn (Booking $booking): string => $booking->refundRequestState() ?? 'none');

        return [
            'requested' => $all->get('requested', collect())->values(),
            'approved' => $all->get('approved', collect())->values(),
            'closed' => $all->get('rejected', collect())->concat($all->get('paid', collect()))
                ->sortByDesc('refund_requested_at')->values(),
        ];
    }

    /**
     * What a guest can do about their bookings: cancel, ask for money back, or follow a request.
     *
     * @return array{cancellable: Collection<int, Booking>, refundable: Collection<int, Booking>, requests: Collection<int, Booking>}
     */
    public function overviewFor(User $user): array
    {
        $bookings = $user->bookings()->with('room.roomType')->latest('check_in')->latest('id')->get();

        return [
            'cancellable' => $bookings
                ->filter(fn (Booking $booking): bool => $booking->isConfirmed() || $booking->isAwaitingApproval())
                ->values(),
            'refundable' => $bookings
                ->filter(fn (Booking $booking): bool => $booking->status === BookingStatus::Cancelled
                    && $booking->refund_requested_at === null
                    && $booking->hasMoneyToRefund())
                ->values(),
            'requests' => $bookings
                ->filter(fn (Booking $booking): bool => $booking->refund_requested_at !== null)
                ->sortByDesc('refund_requested_at')
                ->values(),
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @throws BookingException */
    private function mustBeAwaitingDecision(Booking $booking): void
    {
        if ($booking->refundRequestState() !== 'requested') {
            throw new BookingException(__('This refund request was already decided or closed.'));
        }
    }

    private function lock(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /** @return Collection<int, User> */
    private function deskStaff(): Collection
    {
        return User::query()
            ->whereIn('role', [UserRole::Owner->value, UserRole::Manager->value, UserRole::Receptionist->value])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->get();
    }

    /** A failed notification never stops the refund work. */
    private function tell(Collection $users, object $notification): void
    {
        foreach ($users->filter() as $user) {
            try {
                $user->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
