<?php

namespace App\Http\Requests;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The payment slip is not accepted. The guest sees the reason and can upload a new slip.
 * Errors go to the "rejection" bag so they show under this form only.
 */
class RejectPaymentSlipRequest extends FormRequest
{
    protected $errorBag = 'rejection';

    public function authorize(): bool
    {
        return Gate::allows('create', Payment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:255']];
    }
}
