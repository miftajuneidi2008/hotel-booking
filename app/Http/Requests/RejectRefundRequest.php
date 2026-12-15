<?php

namespace App\Http\Requests;

use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Staff reject a guest's refund request. The guest reads the reason. Errors go to the "refund_decision" bag.
 */
class RejectRefundRequest extends FormRequest
{
    protected $errorBag = 'refund_decision';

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
