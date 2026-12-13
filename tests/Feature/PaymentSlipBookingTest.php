<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Notifications\PaymentSlipSubmittedNotification;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Online bookings with a payment slip: the receptionist approves the slip before the booking is confirmed
 * and the room is taken.
 */
class PaymentSlipBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /** @return array<string, mixed> */
    private function dates(): array
    {
        return [
            'checkin' => today()->addDays(5)->toDateString(),
            'checkout' => today()->addDays(7)->toDateString(),
            'guests' => 2,
        ];
    }

    /** @return array<string, mixed> */
    private function payload(RoomType $type, array $override = []): array
    {
        return $override + $this->dates() + [
            'type' => $type->slug,
            'guest_name' => 'Abebe Kebede',
            'guest_phone' => '+251 911 000 000',
            'payment_method' => 'telebirr',
            'payment_reference' => 'TB123456',
            'payment_slip' => UploadedFile::fake()->image('slip.png'),
        ];
    }

    private function pendingBooking(RoomType $type, ?User $guest = null): Booking
    {
        $guest ??= User::factory()->create();

        $this->actingAs($guest)->post(route('booking.store'), $this->payload($type))->assertSessionHasNoErrors();

        return Booking::query()->latest('id')->firstOrFail();
    }

    private function approve(User $desk, Booking $booking, array $override = [])
    {
        return $this->actingAs($desk)->patch(route('staff.bookings.payment.approve', $booking), $override + [
            'amount' => (float) $booking->total_amount,
            'method' => 'telebirr',
            'reference' => 'TB123456',
        ]);
    }

    public function test_the_guest_must_attach_a_payment_slip_image(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();

        $this->actingAs($guest)->post(route('booking.store'), $this->payload($type, ['payment_slip' => null]))
            ->assertSessionHasErrors('payment_slip');

        $this->actingAs($guest)->post(route('booking.store'), $this->payload($type, ['payment_slip' => UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf')]))
            ->assertSessionHasErrors('payment_slip');

        $this->actingAs($guest)->post(route('booking.store'), $this->payload($type, ['payment_method' => 'cash']))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_room_stays_free_until_the_receptionist_approves(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();

        $booking = $this->pendingBooking($type);

        $this->assertSame(BookingStatus::PendingApproval, $booking->status);
        $this->assertCount(1, app(BookingService::class)->availableRooms($booking->check_in->toDateString(), $booking->check_out->toDateString(), 2));
    }

    public function test_approving_confirms_the_booking_takes_the_room_and_records_the_payment(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2, 'base_rate' => 1000]);
        Room::factory()->for($type)->create();
        $desk = User::factory()->receptionist()->create();
        $booking = $this->pendingBooking($type);

        $this->approve($desk, $booking)->assertRedirect(route('staff.bookings.show', $booking));

        $booking = $booking->fresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame($desk->id, $booking->payment_reviewed_by);
        $this->assertEqualsWithDelta(2000.0, $booking->amountPaid(), 0.01);
        $this->assertEqualsWithDelta(0.0, $booking->balanceDue(), 0.01);
        $this->assertSame(PaymentMethod::Telebirr, $booking->payments()->firstOrFail()->method);
        $this->assertCount(0, app(BookingService::class)->availableRooms($booking->check_in->toDateString(), $booking->check_out->toDateString(), 2));
    }

    public function test_a_reference_is_needed_to_approve_a_bank_or_telebirr_payment(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $desk = User::factory()->receptionist()->create();
        $booking = $this->pendingBooking($type);

        $this->approve($desk, $booking, ['reference' => ''])
            ->assertSessionHasErrors('reference', null, 'approval');

        $this->assertSame(BookingStatus::PendingApproval, $booking->fresh()->status);
    }

    public function test_approval_moves_the_booking_to_another_free_room_of_the_same_type(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        $first = Room::factory()->for($type)->create(['number' => '101', 'floor' => 1]);
        $second = Room::factory()->for($type)->create(['number' => '102', 'floor' => 1]);
        $desk = User::factory()->receptionist()->create();

        $booking = $this->pendingBooking($type);
        $this->assertSame($first->id, $booking->room_id);

        // Somebody else took the first room while the slip was waiting.
        Booking::factory()->for($first)->create(['check_in' => $booking->check_in->toDateString(), 'check_out' => $booking->check_out->toDateString()]);

        $this->approve($desk, $booking)->assertSessionMissing('error');

        $booking = $booking->fresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame($second->id, $booking->room_id);
    }

    public function test_approval_fails_when_no_room_of_the_type_is_left(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        $room = Room::factory()->for($type)->create();
        $desk = User::factory()->receptionist()->create();

        $booking = $this->pendingBooking($type);
        Booking::factory()->for($room)->create(['check_in' => $booking->check_in->toDateString(), 'check_out' => $booking->check_out->toDateString()]);

        $this->approve($desk, $booking)->assertSessionHas('error');

        $this->assertSame(BookingStatus::PendingApproval, $booking->fresh()->status);
        $this->assertSame(0, $booking->payments()->count());
    }

    public function test_rejecting_keeps_the_booking_waiting_and_the_guest_can_send_a_new_slip(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();
        $desk = User::factory()->receptionist()->create();
        $booking = $this->pendingBooking($type, $guest);
        $oldPath = $booking->payment_slip_path;

        $this->actingAs($desk)->patch(route('staff.bookings.payment.reject', $booking), ['reason' => 'Amount is too low'])
            ->assertRedirect();

        $booking = $booking->fresh();
        $this->assertSame(BookingStatus::PendingApproval, $booking->status);
        $this->assertSame('Amount is too low', $booking->payment_rejection_reason);

        $this->actingAs($guest)->get(route('my-bookings.show', $booking))->assertOk()->assertSee('Amount is too low');

        $this->actingAs($guest)->post(route('my-bookings.payment-slip', $booking), [
            'payment_method' => 'bank_transfer',
            'payment_reference' => 'FT-9',
            'payment_slip' => UploadedFile::fake()->image('new-slip.jpg'),
        ])->assertRedirect(route('my-bookings.show', $booking));

        $booking = $booking->fresh();
        $this->assertNull($booking->payment_rejection_reason);
        $this->assertNotSame($oldPath, $booking->payment_slip_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($booking->payment_slip_path);
    }

    public function test_a_rejection_needs_a_reason(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $desk = User::factory()->receptionist()->create();
        $booking = $this->pendingBooking($type);

        $this->actingAs($desk)->patch(route('staff.bookings.payment.reject', $booking), ['reason' => ''])
            ->assertSessionHasErrors('reason', null, 'rejection');
    }

    public function test_a_guest_cannot_approve_a_payment(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();
        $booking = $this->pendingBooking($type, $guest);

        $this->approve($guest, $booking)->assertForbidden();

        $this->assertSame(BookingStatus::PendingApproval, $booking->fresh()->status);
    }

    public function test_only_the_guest_and_the_front_desk_can_open_the_slip(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();
        $booking = $this->pendingBooking($type, $guest);

        $this->actingAs($guest)->get(route('payment-slips.show', $booking))->assertOk();
        $this->actingAs(User::factory()->receptionist()->create())->get(route('payment-slips.show', $booking))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('payment-slips.show', $booking))->assertForbidden();
    }

    public function test_a_guest_can_cancel_a_booking_that_is_waiting_for_approval(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();
        $booking = $this->pendingBooking($type, $guest);

        $this->actingAs($guest)->patch(route('my-bookings.cancel', $booking), ['reason' => 'Changed my mind'])->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_the_same_guest_cannot_send_the_same_request_twice(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        Room::factory()->for($type)->create();
        $guest = User::factory()->create();

        $this->pendingBooking($type, $guest);

        $this->actingAs($guest)->post(route('booking.store'), $this->payload($type))->assertSessionHas('error');

        $this->assertSame(1, Booking::query()->count());
    }

    public function test_front_desk_staff_are_notified_when_a_slip_is_sent(): void
    {
        Notification::fake();

        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $desk = User::factory()->receptionist()->create();
        $manager = User::factory()->role(UserRole::Manager)->create();
        $housekeeper = User::factory()->role(UserRole::Housekeeping)->create();

        $this->pendingBooking($type);

        Notification::assertSentTo($desk, PaymentSlipSubmittedNotification::class);
        Notification::assertSentTo($manager, PaymentSlipSubmittedNotification::class);
        Notification::assertNotSentTo($housekeeper, PaymentSlipSubmittedNotification::class);
    }

    public function test_the_front_desk_page_lists_slips_waiting_for_approval(): void
    {
        $type = RoomType::factory()->create(['capacity' => 2]);
        Room::factory()->for($type)->create();
        $booking = $this->pendingBooking($type);

        $this->actingAs(User::factory()->receptionist()->create())
            ->get(route('staff.front-desk'))
            ->assertOk()
            ->assertSee($booking->guest_name);
    }
}
