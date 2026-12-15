{{-- One refund request: what the guest asked, and the staff actions for where it stands. Needs $booking. --}}
@php
    $state = $booking->refundRequestState();
    $badge = match ($state) {
        'requested' => ['bg-amber-100 text-amber-800', __('Waiting for a decision')],
        'approved' => ['bg-blue-100 text-blue-800', __('Approved, to be paid')],
        'rejected' => ['bg-red-100 text-red-800', __('Rejected')],
        default => ['bg-green-100 text-green-800', __('Paid')],
    };
    $limit = config('payments.refund_approval_amount');
    $most = $booking->refundableAmount();
    // Show validation errors only on the request that was being decided.
    $failed = (string) old('refund_booking') === (string) $booking->id;
    $input = 'mt-1 block w-full';
@endphp

<div id="refund-request-{{ $booking->id }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-semibold text-gray-900">{{ $booking->guest_name }}</p>
            <p class="text-sm text-gray-600">
                <a href="{{ route('staff.bookings.show', $booking) }}" class="underline">{{ $booking->reference }}</a>
                &middot; {{ __($booking->room->roomType->name) }}
                &middot; {{ $booking->check_in->translatedFormat('M j') }} &ndash; {{ $booking->check_out->translatedFormat('M j, Y') }}
            </p>
        </div>
        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge[0] }}">{{ $badge[1] }}</span>
    </div>

    <dl class="grid gap-4 text-sm sm:grid-cols-3">
        <div>
            <dt class="text-gray-500">{{ __('Asked on') }}</dt>
            <dd class="mt-1 text-gray-900">{{ $booking->refund_requested_at->translatedFormat('M j, Y H:i') }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('Cancelled') }}</dt>
            <dd class="mt-1 text-gray-900">{{ $booking->cancelled_at?->translatedFormat('M j, Y') ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-gray-500">{{ __('Paid by the guest') }}</dt>
            <dd class="mt-1 text-gray-900">
                @if ($booking->amountPaid() > 0)
                    ETB {{ number_format($booking->amountPaid(), 2) }}
                @elseif ($booking->payment_slip_path)
                    {{ __('Nothing on the bill. A payment slip was sent.') }}
                @else
                    ETB 0.00
                @endif
            </dd>
        </div>
        <div class="sm:col-span-3">
            <dt class="text-gray-500">{{ __('Reason from the guest') }}</dt>
            <dd class="mt-1 text-gray-900">{{ $booking->refund_request_reason }}</dd>
        </div>
    </dl>

    @if ($booking->payment_slip_path)
        <a href="{{ route('payment-slips.show', $booking) }}" target="_blank" rel="noopener" class="inline-block text-sm text-indigo-600 hover:text-indigo-900">{{ __('View payment slip') }} &rarr;</a>
    @endif

    {{-- Decision made: show who decided and what is left to do --}}
    @if ($booking->refund_decision)
        <p class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700">
            @if ($state === 'rejected')
                {{ __('Rejected by :name on :date:', ['name' => $booking->refundDecider?->name ?? '—', 'date' => $booking->refund_decided_at->translatedFormat('M j, Y H:i')]) }}
                {{ $booking->refund_decision_note }}
            @else
                {{ __('Approved by :name on :date: ETB :amount.', ['name' => $booking->refundDecider?->name ?? '—', 'date' => $booking->refund_decided_at->translatedFormat('M j, Y H:i'), 'amount' => number_format((float) $booking->refund_approved_amount, 2)]) }}
                @if ($booking->refund_decision_note) {{ $booking->refund_decision_note }} @endif
            @endif
        </p>
    @endif

    {{-- Waiting for a decision --}}
    @if ($state === 'requested')
        @can('create', \App\Models\Payment::class)
            @if ($failed && $errors->getBag('refund_decision')->any())
                <div role="alert" class="rounded-md bg-red-50 px-4 py-3 text-sm text-red-700">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($errors->getBag('refund_decision')->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-4 border-t border-gray-100 pt-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('staff.refund-request.approve', $booking) }}" class="space-y-3"
                      onsubmit="return confirm(@js(__('Approve this refund?')))">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="refund_booking" value="{{ $booking->id }}">
                    <h4 class="font-medium text-gray-800">{{ __('Approve') }}</h4>
                    <div>
                        <x-input-label :for="'approve_amount_'.$booking->id" :value="__('Amount to pay back (ETB)')" />
                        <x-text-input :id="'approve_amount_'.$booking->id" name="amount" type="number" min="0.01" max="{{ $most }}" step="0.01" required class="{{ $input }}"
                                      :value="$failed ? old('amount') : number_format($most, 2, '.', '')" />
                        <p class="mt-1 text-xs text-gray-500">
                            {{ __('Up to ETB :max. Pay less to keep a cancellation fee.', ['max' => number_format($most, 2)]) }}
                            @if ($limit !== null)
                                {{ __('More than ETB :limit needs a manager or the owner.', ['limit' => number_format((float) $limit, 2)]) }}
                            @endif
                        </p>
                    </div>
                    <div>
                        <x-input-label :for="'approve_note_'.$booking->id" :value="__('Note for the guest (optional)')" />
                        <x-text-input :id="'approve_note_'.$booking->id" name="note" type="text" maxlength="255" class="{{ $input }}" :value="$failed ? old('note') : ''" />
                    </div>
                    <x-primary-button>{{ __('Approve refund') }}</x-primary-button>
                </form>

                <form method="POST" action="{{ route('staff.refund-request.reject', $booking) }}" class="space-y-3"
                      onsubmit="return confirm(@js(__('Reject this refund request?')))">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="refund_booking" value="{{ $booking->id }}">
                    <h4 class="font-medium text-gray-800">{{ __('Reject') }}</h4>
                    <div>
                        <x-input-label :for="'reject_reason_'.$booking->id" :value="__('Reason (the guest will read it)')" />
                        <x-text-input :id="'reject_reason_'.$booking->id" name="reason" type="text" required maxlength="255" class="{{ $input }}" :value="$failed ? old('reason') : ''" />
                    </div>
                    <x-danger-button>{{ __('Reject request') }}</x-danger-button>
                </form>
            </div>
        @endcan
    @endif

    {{-- Approved: pay it --}}
    @if ($state === 'approved')
        @can('create', \App\Models\Payment::class)
            <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4 text-sm">
                @if ($booking->amountPaid() > 0)
                    <p class="text-gray-700">{{ __('Pay it back with "Record a refund" on the guest bill. The request closes by itself when the full amount is paid.') }}</p>
                    <x-link-button :href="route('staff.folio.show', $booking).'#payments'">{{ __('Open guest bill') }}</x-link-button>
                @else
                    <p class="text-gray-700">{{ __('No payment was recorded on the bill. Pay the guest back outside the system, then close the request.') }}</p>
                    <form method="POST" action="{{ route('staff.refund-request.resolve', $booking) }}" onsubmit="return confirm(@js(__('The guest was paid back?')))">
                        @csrf
                        @method('PATCH')
                        <x-secondary-button type="submit">{{ __('Mark as paid') }}</x-secondary-button>
                    </form>
                @endif
            </div>
        @endcan
    @endif
</div>
