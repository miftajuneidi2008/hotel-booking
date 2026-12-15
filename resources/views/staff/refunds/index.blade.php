<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Refund requests') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-10">
            <x-auth-session-status :status="session('status')" />

            @session('error')
                <p role="alert" class="font-medium text-sm text-red-600">{{ $value }}</p>
            @endsession

            <p class="text-sm text-gray-600">
                {{ __('A guest asks for money back after cancelling. Approve it for an amount or reject it with a reason, then pay an approved refund on the guest bill. The guest is told at each step.') }}
            </p>

            <section aria-labelledby="waiting-heading" class="space-y-4">
                <h3 id="waiting-heading" class="font-semibold text-gray-800">
                    {{ __('Waiting for a decision') }}
                    <span class="ms-1 text-sm font-normal text-gray-500">({{ $queue['requested']->count() }})</span>
                </h3>
                @forelse ($queue['requested'] as $booking)
                    @include('staff.refunds._request', ['booking' => $booking])
                @empty
                    <p class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-500">{{ __('No refund request is waiting.') }}</p>
                @endforelse
            </section>

            <section aria-labelledby="approved-heading" class="space-y-4">
                <h3 id="approved-heading" class="font-semibold text-gray-800">
                    {{ __('Approved, not paid yet') }}
                    <span class="ms-1 text-sm font-normal text-gray-500">({{ $queue['approved']->count() }})</span>
                </h3>
                @forelse ($queue['approved'] as $booking)
                    @include('staff.refunds._request', ['booking' => $booking])
                @empty
                    <p class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-500">{{ __('Nothing to pay back.') }}</p>
                @endforelse
            </section>

            @if ($queue['closed']->isNotEmpty())
                <section aria-labelledby="closed-heading" class="space-y-4">
                    <h3 id="closed-heading" class="font-semibold text-gray-800">{{ __('Closed') }}</h3>
                    @foreach ($queue['closed']->take(30) as $booking)
                        @include('staff.refunds._request', ['booking' => $booking])
                    @endforeach
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
