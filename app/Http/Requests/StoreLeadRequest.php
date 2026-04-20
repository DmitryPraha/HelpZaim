<?php

namespace App\Http\Requests;

use App\Models\LeadRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service' => ['required', 'string', Rule::in(array_keys(LeadRequest::serviceOptions()))],
            'amount' => ['nullable', 'string', 'max:120'],
            'contact' => ['required', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:20480'],
            'source_page' => ['nullable', 'string', 'max:255'],
            'return_to' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'string', 'max:255'],
            'form_started_at' => ['required', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $honeypot = trim((string) $this->input((string) config('security.anti_abuse.honeypot_field', 'website'), ''));
            if ($honeypot !== '') {
                $validator->errors()->add('contact', 'Не удалось принять заявку. Попробуйте отправить её ещё раз.');
            }

            $submittedAt = (int) $this->input('form_started_at', 0);
            $minSeconds = max(0, (int) config('security.anti_abuse.minimum_form_fill_seconds', 2));
            $maxSeconds = max($minSeconds + 1, (int) config('security.anti_abuse.maximum_form_age_seconds', 86400));
            $delta = now()->timestamp - $submittedAt;

            if ($delta < $minSeconds || $delta > $maxSeconds) {
                $validator->errors()->add('contact', 'Форма устарела. Обновите страницу и отправьте заявку ещё раз.');
            }
        });
    }
}
