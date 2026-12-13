<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows a payment slip image. Slips are kept on the private disk, so only the guest who booked and the
 * front desk staff can open them (the same rule as viewing the booking).
 */
class PaymentSlipController extends Controller
{
    public function show(Booking $booking): StreamedResponse
    {
        Gate::authorize('view', $booking);

        $disk = Storage::disk('local');

        abort_if($booking->payment_slip_path === null || ! $disk->exists($booking->payment_slip_path), 404);

        return $disk->response($booking->payment_slip_path, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
