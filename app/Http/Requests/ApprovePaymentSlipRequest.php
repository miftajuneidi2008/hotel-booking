<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The receptionist checked the payment slip and confirms the money arrived.
 * Errors go to the "approval" bag so they show under this form only.
 */
class ApprovePaymentSlipRequest extends FormRequest
{
    protected $errorBag = 'approval';

    public function authorize(): bool
    {
        return Gate::allows('create', Payment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => [
                Rule::requiredIf(fn (): bool => $this->input('method') !== PaymentMethod::Cash->value),
                'nullable', 'string', 'max:100',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reference.required' => 'Enter the reference number from the payment slip.'];
    }
}
