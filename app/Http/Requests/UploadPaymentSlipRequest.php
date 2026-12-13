<?php

namespace App\Http\Requests;

use App\Support\PaymentSlipRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A new payment slip for a booking that is waiting for payment approval (for example after the first one was rejected).
 */
class UploadPaymentSlipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploadPaymentSlip', $this->route('booking')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return PaymentSlipRules::rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PaymentSlipRules::messages();
    }
}
