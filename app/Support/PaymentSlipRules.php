<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by every form where a guest sends a payment slip:
 * the booking review page and the "upload a new slip" box on the booking page.
 */
final class PaymentSlipRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'payment_method' => ['required', Rule::in(self::methods())],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_slip' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'payment_method.required' => __('Choose how you paid.'),
            'payment_slip.required' => __('Attach a photo or screenshot of your payment slip.'),
            'payment_slip.image' => __('The payment slip must be a photo or screenshot (JPG, PNG or WebP).'),
            'payment_slip.mimes' => __('The payment slip must be a photo or screenshot (JPG, PNG or WebP).'),
            'payment_slip.max' => __('The payment slip must be smaller than 5 MB.'),
            'payment_slip.uploaded' => __('The payment slip could not be uploaded. Please try a smaller photo.'),
        ];
    }

    /**
     * How a guest can pay without being at the hotel.
     *
     * @return list<PaymentMethod>
     */
    public static function paymentMethods(): array
    {
        return [PaymentMethod::BankTransfer, PaymentMethod::Telebirr];
    }

    /** @return list<string> */
    private static function methods(): array
    {
        return array_map(fn (PaymentMethod $method): string => $method->value, self::paymentMethods());
    }
}
