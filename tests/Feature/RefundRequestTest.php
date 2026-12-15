<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentKind;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Notifications\RefundDecisionNotification;
use App\Notifications\RefundRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A guest cancels and asks for money back; staff approve (with an amount) or reject (with a reason),
 * then pay an approved refund on the guest bill. The guest is told at each step.
 */
class RefundRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    private User $desk;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->guest = User::factory()->create();
        $this->desk = User::factory()->receptionist()->create();
        $this->manager = User::factory()->create(['role' => 'manager']);

        config(['payments.refund_approval_amount' => 1000]);
    }

    /** A confirmed online booking, with $paid already on the bill. */
    private function booking(float $paid = 800, array $overrides = []): Booking
    {
        $booking = Booking::factory()
            ->for(Room::factory()->for(RoomType::factory()->create(['capacity' => 2])))
            ->create($overrides + [
                'user_id' => $this->guest->id,
                'status' => BookingStatus::Confirmed,
                'total_amount' => 1800,
            ]);

        if ($paid > 0) {
            Payment::factory()->create(['booking_id' => $booking->id, 'amount' => $paid, 'original_amount' => $paid]);
        }

        return $booking;
    }

    /** A cancelled booking whose guest already asked for the money back. */
    private function requested(float $paid = 800): Booking
    {
        return $this->booking($paid, [
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => 'Plans changed',
            'refund_requested_at' => now(),
            'refund_request_reason' => 'Plans changed',
        ]);
    }

    private function approve(User $by, Booking $booking, array $data = [])
    {
        return $this->actingAs($by)->patch(route('staff.refund-request.approve', $booking), $data + ['amount' => 800]);
    }

    // ----- the guest's side ----------------------------------------------

    public function test_the_guest_dashboard_links_to_cancel_and_refunds(): void
    {
        $this->actingAs($this->guest)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('my-refunds.index'), false);
    }

    public function test_the_refunds_page_lists_what_the_guest_can_cancel_and_ask_back(): void
    {
        $confirmed = $this->booking(800);
        $cancelled = $this->booking(500, ['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => 'x']);

        $this->actingAs($this->guest)->get(route('my-refunds.index'))
            ->assertOk()
            ->assertSee($confirmed->reference)
            ->assertSee($cancelled->reference);
    }

    public function test_a_guest_can_cancel_and_ask_for_a_refund_in_one_step(): void
    {
        Notification::fake();
        $booking = $this->booking(800);

        $this->actingAs($this->guest)
            ->patch(route('my-bookings.cancel', $booking), ['reason' => 'Plans changed', 'request_refund' => 1])
            ->assertRedirect(route('my-bookings.show', $booking))
            ->assertSessionHas('status');

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertNotNull($booking->refund_requested_at);
        $this->assertSame('requested', $booking->refundRequestState());

        Notification::assertSentTo($this->desk, RefundRequestedNotification::class);
    }

    public function test_cancelling_without_the_box_does_not_ask_for_a_refund(): void
    {
        $booking = $this->booking(800);

        $this->actingAs($this->guest)->patch(route('my-bookings.cancel', $booking), ['reason' => 'Plans changed']);

        $this->assertNull($booking->fresh()->refund_requested_at);
    }

    public function test_cancelling_a_booking_with_nothing_paid_creates_no_request(): void
    {
        $booking = $this->booking(0);

        $this->actingAs($this->guest)
            ->patch(route('my-bookings.cancel', $booking), ['reason' => 'Plans changed', 'request_refund' => 1])
            ->assertSessionHas('status');

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->refund_requested_at);
    }

    public function test_a_guest_can_ask_for_a_refund_once_after_cancelling(): void
    {
        $booking = $this->booking(800, ['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => 'x']);

        $this->actingAs($this->guest)->post(route('my-bookings.refund-request', $booking), ['reason' => 'Illness'])
            ->assertSessionHas('status');

        $this->assertSame('Illness', $booking->fresh()->refund_request_reason);

        $this->actingAs($this->guest)->post(route('my-bookings.refund-request', $booking), ['reason' => 'Again'])
            ->assertForbidden();
    }

    // ----- staff decide --------------------------------------------------

    public function test_staff_can_approve_a_refund_for_less_than_the_guest_paid(): void
    {
        Notification::fake();
        $booking = $this->requested(800);

        $this->approve($this->desk, $booking, ['amount' => 600, 'note' => 'Minus the first night'])->assertSessionHas('status');

        $booking->refresh();
        $this->assertSame('approved', $booking->refundRequestState());
        $this->assertEqualsWithDelta(600.0, (float) $booking->refund_approved_amount, 0.01);
        $this->assertSame($this->desk->id, $booking->refund_decided_by);
        $this->assertNotNull($booking->refund_decided_at);

        Notification::assertSentTo($this->guest, RefundDecisionNotification::class);
    }

    public function test_a_refund_cannot_be_approved_for_more_than_the_guest_paid(): void
    {
        $booking = $this->requested(800);

        $this->approve($this->desk, $booking, ['amount' => 900])->assertSessionHas('error');

        $this->assertSame('requested', $booking->fresh()->refundRequestState());
    }

    public function test_a_large_refund_can_only_be_approved_by_a_manager(): void
    {
        $booking = $this->requested(1500);

        $this->approve($this->desk, $booking, ['amount' => 1500])->assertSessionHas('error');
        $this->assertSame('requested', $booking->fresh()->refundRequestState());

        $this->approve($this->manager, $booking, ['amount' => 1500])->assertSessionHas('status');
        $this->assertSame('approved', $booking->fresh()->refundRequestState());
    }

    public function test_staff_can_reject_with_a_reason_and_the_guest_can_read_it(): void
    {
        Notification::fake();
        $booking = $this->requested(800);

        $this->actingAs($this->desk)->patch(route('staff.refund-request.reject', $booking), ['reason' => ''])
            ->assertSessionHasErrors('reason', null, 'refund_decision');

        $this->actingAs($this->desk)->patch(route('staff.refund-request.reject', $booking), ['reason' => 'Non-refundable rate'])
            ->assertSessionHas('status');

        $booking->refresh();
        $this->assertSame('rejected', $booking->refundRequestState());
        $this->assertFalse($booking->hasPendingRefundRequest());
        Notification::assertSentTo($this->guest, RefundDecisionNotification::class);

        $this->actingAs($this->guest)->get(route('my-bookings.show', $booking))
            ->assertOk()
            ->assertSee('Non-refundable rate');

        // A rejected request cannot be sent again.
        $this->actingAs($this->guest)->post(route('my-bookings.refund-request', $booking), ['reason' => 'Please'])->assertForbidden();
    }

    public function test_a_request_can_only_be_decided_once(): void
    {
        $booking = $this->requested(800);

        $this->approve($this->desk, $booking)->assertSessionHas('status');

        $this->actingAs($this->desk)->patch(route('staff.refund-request.reject', $booking), ['reason' => 'Changed my mind'])
            ->assertSessionHas('error');

        $this->assertSame('approved', $booking->fresh()->refundRequestState());
    }

    public function test_a_guest_cannot_decide_or_see_the_staff_queue(): void
    {
        $booking = $this->requested(800);

        $this->actingAs($this->guest)->patch(route('staff.refund-request.approve', $booking), ['amount' => 800])->assertForbidden();
        $this->actingAs($this->guest)->patch(route('staff.refund-request.reject', $booking), ['reason' => 'No'])->assertForbidden();
        $this->actingAs($this->guest)->get(route('staff.refund-requests.index'))->assertForbidden();

        $this->assertSame('requested', $booking->fresh()->refundRequestState());
    }

    public function test_the_staff_queue_shows_requests_waiting_for_a_decision(): void
    {
        $booking = $this->requested(800);

        $this->actingAs($this->desk)->get(route('staff.refund-requests.index'))
            ->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('Plans changed');
    }

    // ----- paying an approved refund -------------------------------------

    public function test_recording_the_approved_amount_settles_the_request_and_tells_the_guest(): void
    {
        $booking = $this->requested(800);
        $this->approve($this->desk, $booking, ['amount' => 600]);

        Notification::fake();

        // Part of it: still open.
        $this->actingAs($this->desk)->post(route('staff.payments.refund', $booking), ['amount' => 200, 'method' => 'cash', 'reason' => 'Approved refund'])
            ->assertSessionHas('status');
        $this->assertSame('approved', $booking->fresh()->refundRequestState());
        Notification::assertNothingSent();

        // The rest: settled.
        $this->actingAs($this->desk)->post(route('staff.payments.refund', $booking), ['amount' => 400, 'method' => 'cash', 'reason' => 'Approved refund'])
            ->assertSessionHas('status');

        $this->assertSame('paid', $booking->fresh()->refundRequestState());
        Notification::assertSentTo($this->guest, RefundDecisionNotification::class);
        $this->assertSame(2, Payment::query()->where('kind', PaymentKind::Refund->value)->count());
    }

    public function test_an_approved_refund_with_nothing_on_the_bill_is_closed_by_hand(): void
    {
        $booking = $this->requested(0);
        $booking->update(['payment_slip_path' => 'payment-slips/slip.png', 'total_amount' => 900]);

        // Closing before approving is not allowed.
        $this->actingAs($this->desk)->patch(route('staff.refund-request.resolve', $booking))->assertSessionHas('error');

        $this->approve($this->desk, $booking, ['amount' => 900])->assertSessionHas('status');
        $this->assertSame('approved', $booking->fresh()->refundRequestState());

        $this->actingAs($this->desk)->patch(route('staff.refund-request.resolve', $booking))->assertSessionHas('status');
        $this->assertSame('paid', $booking->fresh()->refundRequestState());
    }
}
