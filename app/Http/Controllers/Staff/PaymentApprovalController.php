<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApprovePaymentSlipRequest;
use App\Http\Requests\RejectPaymentSlipRequest;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;

/**
 * The receptionist checks the payment slip a guest sent with an online booking.
 * Approving confirms the booking and takes the room; rejecting asks the guest for a new slip.
 * Routes are limited to desk staff by the "manage-bookings" gate.
 */
class PaymentApprovalController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function approve(ApprovePaymentSlipRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookings->approvePayment($booking, $request->validated(), $request->user());
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('staff.bookings.show', $booking)
            ->with('status', "Payment approved. Booking {$booking->reference} is confirmed.");
    }

    public function reject(RejectPaymentSlipRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookings->rejectPayment($booking, $request->validated('reason'), $request->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('staff.bookings.show', $booking)
            ->with('status', "Payment slip rejected. The guest can upload a new one for booking {$booking->reference}.");
    }
}
