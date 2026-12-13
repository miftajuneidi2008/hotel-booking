<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Site settings') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-auth-session-status :status="session('status')" />

            <form method="POST" action="{{ route('admin.settings.site.update') }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-8">
                @csrf
                @method('PUT')

                <section class="space-y-4">
                    <h3 class="font-semibold text-gray-800">{{ __('Website name') }}</h3>
                    <p class="text-sm text-gray-500">{{ __('Shown in the top menu, the dashboard, the footer and the browser tab.') }}</p>

                    <div>
                        <x-input-label for="site_name" :value="__('Name')" />
                        <x-text-input id="site_name" name="site_name" type="text" class="mt-1 block w-full" maxlength="60" required
                                      :value="old('site_name', $values['site_name'])" />
                        <x-input-error :messages="$errors->get('site_name')" class="mt-2" />
                    </div>
                </section>

                <section class="space-y-4">
                    <h3 class="font-semibold text-gray-800">{{ __('Payment instructions') }}</h3>
                    <p class="text-sm text-gray-500">{{ __('Shown to guests when they book. Write where they should send the money, for example your bank account and Telebirr number.') }}</p>

                    <div>
                        <x-input-label for="payment_instructions" :value="__('Instructions')" />
                        <textarea id="payment_instructions" name="payment_instructions" rows="4" maxlength="1000"
                                  class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">{{ old('payment_instructions', $values['payment_instructions']) }}</textarea>
                        <x-input-error :messages="$errors->get('payment_instructions')" class="mt-2" />
                    </div>
                </section>

                <div class="flex items-center justify-between gap-4">
                    <x-primary-button>{{ __('Save') }}</x-primary-button>

                    @if ($last)
                        <p class="text-xs text-gray-500">
                            {{ __('Last changed') }} {{ \App\Support\PropertyTime::local($last->updated_at)->format('M j, Y g:i A') }}
                            @if ($last->updater) &middot; {{ $last->updater->name }} @endif
                        </p>
                    @endif
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
