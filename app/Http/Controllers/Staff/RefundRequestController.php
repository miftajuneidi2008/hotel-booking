<?php

namespace App\Http\Controllers\Staff;

use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveRefundRequest;
use App\Http\Requests\RejectRefundRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\RefundRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The refund requests guests sent: the front desk approves (with the amount) or rejects (with a reason).
 * Paying an approved refund is done with the refund form on the guest bill.
 */
class RefundRequestController extends Controller
{
    public function __construct(private readonly RefundRequestService $refunds) {}

    public function index(): View
    {
        Gate::authorize('create', Payment::class);

        return view('staff.refunds.index', ['queue' => $this->refunds->queue()]);
    }

    public function approve(ApproveRefundRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $booking = $this->refunds->approve($booking, $request->validated('amount'), $request->validated('note'), $request->user());
        } catch (BookingException $e) {
            return $this->back()->withInput()->with('error', $e->getMessage());
        }

        return $this->back()->with('status', __('Refund approved: ETB :amount. Pay it back with "Record a refund" on the guest bill.', [
            'amount' => number_format((float) $booking->refund_approved_amount, 2),
        ]));
    }

    public function reject(RejectRefundRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $booking = $this->refunds->reject($booking, $request->validated('reason'), $request->user());
        } catch (BookingException $e) {
            return $this->back()->withInput()->with('error', $e->getMessage());
        }

        return $this->back()->with('status', __('Refund request rejected. The guest can read the reason.'));
    }

    /** Back to the page the staff member came from (the queue, the booking or the bill). */
    private function back(): RedirectResponse
    {
        return redirect()->back(fallback: route('staff.refund-requests.index'));
    }
}
