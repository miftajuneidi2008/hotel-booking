<x-dashboard-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('My bookings') }}</h2>
    </x-slot>

    <section class="mx-auto max-w-3xl">

        <a href="{{ route('my-bookings.index') }}" class="text-sm font-semibold text-ink hover:underline">&larr; {{ __('My bookings') }}</a>

        @session('status')
            <p class="mt-6 rounded-2xl bg-green-50 px-5 py-4 text-sm font-medium text-green-800">{{ $value }}</p>
        @endsession
        @session('error')
            <p role="alert" class="mt-6 rounded-2xl bg-rose-50 px-5 py-4 text-sm font-medium text-brand-dark">{{ $value }}</p>
        @endsession

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-3xl font-extrabold tracking-tight text-ink">{{ __('Booking :reference', ['reference' => $booking->reference]) }}</h1>
            <x-booking-status-badge :status="$booking->status" />
        </div>

        <dl class="mt-8 grid gap-6 rounded-3xl border border-neutral-200 p-6 sm:grid-cols-2">
            <div>
                <dt class="text-sm text-muted">{{ __('Room') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ __($booking->room->roomType->name) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Guests') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $booking->guests }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Check in') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $booking->check_in->translatedFormat('D, M j, Y') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Check out') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $booking->check_out->translatedFormat('D, M j, Y') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Name') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $booking->guest_name }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">{{ __('Phone') }}</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $booking->guest_phone }}</dd>
            </div>
            <div class="sm:col-span-2 border-t border-neutral-200 pt-6">
                <dt class="text-sm text-muted">{{ __('Total for :nights', ['nights' => trans_choice(':count night|:count nights', $booking->nights())]) }}</dt>
                <dd class="mt-1 text-2xl font-extrabold text-ink">{{ __('ETB') }} {{ number_format($booking->total_amount) }}</dd>
                @if ($booking->isAwaitingApproval())
                    <dd class="mt-1 text-sm text-muted">{{ __('Payment slip sent. Waiting for the receptionist to approve it.') }}</dd>
                @elseif ($booking->amountPaid() > 0)
                    <dd class="mt-1 text-sm text-muted">{{ __('Paid: :paid. Balance payable at the hotel: :balance.', ['paid' => __('ETB').' '.number_format($booking->amountPaid()), 'balance' => __('ETB').' '.number_format(max($booking->balanceDue(), 0))]) }}</dd>
                @else
                    <dd class="mt-1 text-sm text-muted">{{ __('Payable at the hotel.') }}</dd>
                @endif
            </div>
        </dl>

        @if ($booking->isAwaitingApproval())
            <div class="mt-6 rounded-3xl border border-amber-200 bg-amber-50 p-6">
                <h2 class="font-bold text-ink">{{ __('Waiting for payment approval') }}</h2>
                <p class="mt-1 text-sm text-ink">{{ __('The receptionist will check your payment slip. Your room is reserved once it is approved.') }}</p>

                @if ($booking->payment_rejection_reason)
                    <p role="alert" class="mt-4 rounded-2xl bg-rose-50 px-5 py-4 text-sm font-medium text-brand-dark">
                        {{ __('Your payment slip was not accepted: :reason', ['reason' => $booking->payment_rejection_reason]) }}
                        {{ __('Please upload a new one below.') }}
                    </p>
                @endif

                @if ($booking->payment_slip_path)
                    <a href="{{ route('payment-slips.show', $booking) }}" target="_blank" rel="noopener" class="mt-4 inline-block">
                        <img src="{{ route('payment-slips.show', $booking) }}" alt="{{ __('Your payment slip') }}" class="max-h-48 rounded-xl border border-neutral-200">
                    </a>
                @endif

                @can('uploadPaymentSlip', $booking)
                    <details class="mt-6" @if ($booking->payment_rejection_reason || $errors->any()) open @endif>
                        <summary class="cursor-pointer text-sm font-semibold text-ink">{{ __('Upload a new payment slip') }}</summary>

                        <form method="POST" action="{{ route('my-bookings.payment-slip', $booking) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                            @csrf

                            @if ($errors->any())
                                <div role="alert" class="rounded-2xl bg-rose-50 px-5 py-4 text-sm text-brand-dark">
                                    <ul class="list-disc space-y-1 pl-5">
                                        @foreach ($errors->all() as $message)
                                            <li>{{ $message }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @if (filled(config('hotel.payment_instructions')))
                                <div class="whitespace-pre-line rounded-xl bg-white px-4 py-3 text-sm text-ink">{{ config('hotel.payment_instructions') }}</div>
                            @endif

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="payment_method" class="text-sm font-semibold text-ink">{{ __('How did you pay?') }}</label>
                                    <select id="payment_method" name="payment_method" required
                                            class="mt-1 block w-full rounded-xl border-neutral-300 text-sm focus:border-ink focus:ring-ink">
                                        @foreach (\App\Support\PaymentSlipRules::paymentMethods() as $method)
                                            <option value="{{ $method->value }}" @selected(old('payment_method', $booking->payment_slip_method?->value) === $method->value)>{{ __($method->label()) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="payment_reference" class="text-sm font-semibold text-ink">{{ __('Reference number') }} <span class="font-normal text-muted">({{ __('optional') }})</span></label>
                                    <input id="payment_reference" name="payment_reference" type="text" maxlength="100"
                                           value="{{ old('payment_reference', $booking->payment_slip_reference) }}"
                                           class="mt-1 block w-full rounded-xl border-neutral-300 text-sm focus:border-ink focus:ring-ink">
                                </div>
                            </div>

                            <div>
                                <label for="payment_slip" class="text-sm font-semibold text-ink">{{ __('Payment slip (photo or screenshot)') }}</label>
                                <input id="payment_slip" name="payment_slip" type="file" required accept="image/jpeg,image/png,image/webp"
                                       class="mt-1 block w-full text-sm text-ink file:me-4 file:cursor-pointer file:rounded-full file:border-0 file:bg-neutral-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-ink hover:file:bg-neutral-200">
                                <p class="mt-1 text-xs text-muted">{{ __('JPG, PNG or WebP, up to 5 MB.') }}</p>
                            </div>

                            <button type="submit"
                                    class="rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark">
                                {{ __('Send payment slip') }}
                            </button>
                        </form>
                    </details>
                @endcan
            </div>
        @endif

        <x-online-payment :booking="$booking" />

        @if ($booking->status === \App\Enums\BookingStatus::Cancelled)
            <p class="mt-6 text-sm text-muted">{{ __('Cancelled on :date', ['date' => $booking->cancelled_at->translatedFormat('M j, Y')]) }}: {{ $booking->cancellation_reason }}</p>
        @endif

        @if ($booking->refund_requested_at)
            @php($refundState = $booking->refundRequestState())
            <div id="refund-status" role="status" class="mt-6 rounded-2xl px-5 py-4 text-sm {{ $refundState === 'rejected' ? 'bg-rose-50 text-brand-dark' : ($refundState === 'paid' ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-ink') }}">
                <p class="font-semibold">
                    @switch ($refundState)
                        @case ('approved')
                            {{ __('Refund approved: ETB :amount', ['amount' => number_format((float) $booking->refund_approved_amount, 2)]) }}
                            @break
                        @case ('rejected')
                            {{ __('Refund request not approved') }}
                            @break
                        @case ('paid')
                            {{ __('Your refund was paid.') }}
                            @break
                        @default
                            {{ __('Refund requested on :date', ['date' => $booking->refund_requested_at->translatedFormat('M j, Y')]) }}
                    @endswitch
                </p>
                <p class="mt-1 font-medium">
                    @switch ($refundState)
                        @case ('approved')
                            {{ __('The hotel will pay it back to you. You will get a message when it is paid.') }}
                            @break
                        @case ('rejected')
                            {{ $booking->refund_decision_note }}
                            {{ __('If you have a question, please contact the hotel.') }}
                            @break
                        @case ('paid')
                            @break
                        @default
                            {{ __('The hotel will review your request and tell you the answer.') }}
                    @endswitch
                    @if ($refundState === 'approved' && $booking->refund_decision_note)
                        {{ $booking->refund_decision_note }}
                    @endif
                </p>
            </div>
        @endif

        @can('requestRefund', $booking)
            <form id="refund" method="POST" action="{{ route('my-bookings.refund-request', $booking) }}" class="mt-10 rounded-3xl border border-neutral-200 p-6">
                @csrf
                <h2 class="font-bold text-ink">{{ __('Request a refund') }}</h2>
                <p class="mt-1 text-sm text-muted">@if ($booking->amountPaid() > 0)
                        {{ __('You paid ETB :amount. Tell us how you want to get it back.', ['amount' => number_format($booking->amountPaid(), 2)]) }}
                    @else
                        {{ __('You sent a payment slip for this booking. Tell us how you want to get your money back.') }}
                    @endif</p>
                <label for="refund_reason" class="mt-4 block text-sm font-semibold text-ink">{{ __('Reason') }}</label>
                <input id="refund_reason" name="reason" type="text" required maxlength="255" value="{{ old('reason') }}"
                       class="mt-1 block w-full rounded-xl border-neutral-300 text-sm focus:border-ink focus:ring-ink">
                @error('reason')
                    <p class="mt-2 text-sm text-brand-dark">{{ $message }}</p>
                @enderror
                <button type="submit"
                        class="mt-4 rounded-full border border-ink px-5 py-2 text-sm font-semibold text-ink transition hover:bg-ink hover:text-white">
                    {{ __('Request a refund') }}
                </button>
            </form>
        @endcan

        @can('cancel', $booking)
            <form id="cancel" method="POST" action="{{ route('my-bookings.cancel', $booking) }}" class="mt-10 rounded-3xl border border-neutral-200 p-6"
                  onsubmit="return confirm(@js(__('Cancel this booking?')))">
                @csrf
                @method('PATCH')
                <h2 class="font-bold text-ink">{{ __('Cancel this booking') }}</h2>
                <label for="reason" class="mt-4 block text-sm font-semibold text-ink">{{ __('Reason') }}</label>
                <input id="reason" name="reason" type="text" required maxlength="255" value="{{ old('reason') }}"
                       class="mt-1 block w-full rounded-xl border-neutral-300 text-sm focus:border-ink focus:ring-ink">
                @error('reason')
                    <p class="mt-2 text-sm text-brand-dark">{{ $message }}</p>
                @enderror
                @if ($booking->hasMoneyToRefund())
                    <label class="mt-4 flex items-start gap-3 text-sm text-ink">
                        <input type="checkbox" name="request_refund" value="1" @checked(old('reason') === null || old('request_refund')) class="mt-0.5 rounded border-neutral-300 text-ink focus:ring-ink">
                        <span>
                            <span class="font-semibold">{{ __('Also ask the hotel to refund my payment') }}</span>
                            <span class="block text-muted">{{ __('The hotel reviews your request and tells you if it is approved, and for how much.') }}</span>
                        </span>
                    </label>
                @endif
                <button type="submit"
                        class="mt-4 rounded-full border border-ink px-5 py-2 text-sm font-semibold text-ink transition hover:bg-ink hover:text-white">
                    {{ __('Cancel booking') }}
                </button>
            </form>
        @endcan
    </section>
</x-dashboard-layout>