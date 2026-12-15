<x-dashboard-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Cancel & refunds') }}</h2>
            <a href="{{ route('my-bookings.index') }}" class="text-sm font-semibold text-ink hover:underline">{{ __('My bookings') }}</a>
        </div>
    </x-slot>

    <section class="mx-auto max-w-4xl space-y-10">
        @session('status')
            <p class="rounded-2xl bg-green-50 px-5 py-4 text-sm font-medium text-green-800">{{ $value }}</p>
        @endsession

        <p class="text-sm text-muted">{{ __('Need to cancel? You can ask the hotel for your money back at the same time. The hotel reviews every request and tells you if it is approved, and for how much.') }}</p>

        {{-- Bookings that can still be cancelled --}}
        <div aria-labelledby="cancel-heading">
            <h3 id="cancel-heading" class="text-lg font-semibold text-ink">{{ __('Cancel a booking') }}</h3>
            <div class="mt-4 space-y-4">
                @forelse ($cancellable as $booking)
                    <div class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-neutral-200 p-6">
                        <div>
                            <p class="font-bold text-ink">{{ __($booking->room->roomType->name) }}</p>
                            <p class="mt-1 text-sm text-muted">
                                {{ $booking->check_in->translatedFormat('D, M j') }} &ndash; {{ $booking->check_out->translatedFormat('D, M j, Y') }}
                                &middot; {{ __('Reference :reference', ['reference' => $booking->reference]) }}
                            </p>
                            <p class="mt-1 text-sm text-muted">
                                @if ($booking->amountPaid() > 0)
                                    {{ __('You paid ETB :amount.', ['amount' => number_format($booking->amountPaid(), 2)]) }}
                                @elseif ($booking->payment_slip_path)
                                    {{ __('Payment slip sent. Waiting for the receptionist to approve it.') }}
                                @else
                                    {{ __('Nothing paid yet.') }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <x-booking-status-badge :status="$booking->status" />
                            <x-dashboard.button :href="route('my-bookings.show', $booking).'#cancel'">
                                {{ $booking->hasMoneyToRefund() ? __('Cancel & ask for a refund') : __('Cancel booking') }}
                            </x-dashboard.button>
                        </div>
                    </div>
                @empty
                    <p class="rounded-3xl border border-neutral-200 p-6 text-sm text-muted">{{ __('You have no booking that can be cancelled.') }}</p>
                @endforelse
            </div>
        </div>

        {{-- Cancelled bookings with money paid and no request yet --}}
        @if ($refundable->isNotEmpty())
            <div aria-labelledby="ask-heading">
                <h3 id="ask-heading" class="text-lg font-semibold text-ink">{{ __('Ask for a refund') }}</h3>
                <div class="mt-4 space-y-4">
                    @foreach ($refundable as $booking)
                        <div class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-neutral-200 p-6">
                            <div>
                                <p class="font-bold text-ink">{{ __($booking->room->roomType->name) }}</p>
                                <p class="mt-1 text-sm text-muted">
                                    {{ $booking->check_in->translatedFormat('D, M j') }} &ndash; {{ $booking->check_out->translatedFormat('D, M j, Y') }}
                                    &middot; {{ __('Reference :reference', ['reference' => $booking->reference]) }}
                                </p>
                                <p class="mt-1 text-sm text-muted">{{ __('Cancelled on :date', ['date' => $booking->cancelled_at->translatedFormat('M j, Y')]) }}</p>
                            </div>
                            <x-dashboard.button variant="primary" :href="route('my-bookings.show', $booking).'#refund'">{{ __('Request a refund') }}</x-dashboard.button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Refund requests already sent --}}
        <div aria-labelledby="requests-heading">
            <h3 id="requests-heading" class="text-lg font-semibold text-ink">{{ __('My refund requests') }}</h3>
            <div class="mt-4 space-y-4">
                @forelse ($requests as $booking)
                    @php
                        $state = $booking->refundRequestState();
                        $badge = match ($state) {
                            'approved' => ['bg-blue-100 text-blue-800', __('Approved')],
                            'rejected' => ['bg-red-100 text-red-800', __('Not approved')],
                            'paid' => ['bg-green-100 text-green-800', __('Paid')],
                            default => ['bg-amber-100 text-amber-800', __('Waiting for the hotel')],
                        };
                    @endphp
                    <a href="{{ route('my-bookings.show', $booking) }}#refund-status"
                       class="block rounded-3xl border border-neutral-200 p-6 transition hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-bold text-ink">{{ __($booking->room->roomType->name) }}</p>
                                <p class="mt-1 text-sm text-muted">
                                    {{ __('Reference :reference', ['reference' => $booking->reference]) }}
                                    &middot; {{ __('Asked on :date', ['date' => $booking->refund_requested_at->translatedFormat('M j, Y')]) }}
                                </p>
                                @if ($state === 'approved')
                                    <p class="mt-1 text-sm text-muted">{{ __('Approved: ETB :amount', ['amount' => number_format((float) $booking->refund_approved_amount, 2)]) }}</p>
                                @elseif ($state === 'rejected')
                                    <p class="mt-1 text-sm text-muted">{{ $booking->refund_decision_note }}</p>
                                @endif
                            </div>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge[0] }}">{{ $badge[1] }}</span>
                        </div>
                    </a>
                @empty
                    <p class="rounded-3xl border border-neutral-200 p-6 text-sm text-muted">{{ __('You have not asked for a refund.') }}</p>
                @endforelse
            </div>
        </div>
    </section>
</x-dashboard-layout>
