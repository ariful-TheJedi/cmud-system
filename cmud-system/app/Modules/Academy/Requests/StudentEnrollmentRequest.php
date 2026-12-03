<?php

namespace App\Modules\Academy\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'enrollment_code' => ['required', 'string', 'max:100', Rule::unique('enrollments', 'enrollment_code')],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'enrollment_date' => ['required', 'date'],
            'tuition_waiver_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'tuition_waiver_reason' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'transaction_reference' => ['nullable', 'string', 'max:255'],
            'payer_phone' => ['nullable', 'string', 'max:32'],
            'payment_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
