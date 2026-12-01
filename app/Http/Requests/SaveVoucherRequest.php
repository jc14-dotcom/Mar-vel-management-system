<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Voucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $voucher = $this->route('voucher');
        $permission = $voucher instanceof Voucher ? 'vouchers.edit' : 'vouchers.create';

        return $user?->hasPermission($permission) ?? false;
    }

    public function rules(): array
    {
        $voucher = $this->route('voucher');
        $remarkIdRules = ['sometimes', 'nullable', 'integer', 'distinct'];

        if ($voucher instanceof Voucher) {
            $remarkIdRules[] = Rule::exists('voucher_remarks', 'id')->where('voucher_id', $voucher->id);
        } else {
            $remarkIdRules[] = 'prohibited';
        }

        return [
            'record_version' => $this->route('voucher') instanceof Voucher
                ? ['required', 'integer', 'min:1']
                : ['prohibited'],
            'reason' => [
                $this->route('voucher') instanceof Voucher
                    && in_array($this->route('voucher')->status, ['printed', 'reprint_required'], true)
                    ? 'required'
                    : 'nullable',
                'string',
                'max:2000',
            ],
            'voucher_date' => ['required', 'date_format:Y-m-d'],
            'payee' => ['required', 'string', 'max:255'],
            'project_id' => ['required', 'integer', Rule::exists('projects', 'id')],
            'scope_of_work' => ['nullable', 'string', 'max:2000'],
            'expense_category' => ['nullable', 'string', 'max:2000'],
            'prepared_by' => ['sometimes', 'required', 'string', 'max:255'],
            'recommended_by' => ['nullable', 'string', 'max:255'],
            'noted_by' => ['nullable', 'string', 'max:255'],
            'checked_by' => ['nullable', 'string', 'max:255'],
            'approved_by' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:description,amount,line_type'],
            'items.*.description' => ['required', 'string', 'max:2000'],
            'items.*.amount' => [
                'required_if:items.*.line_type,expense,deduction',
                'prohibited_if:items.*.line_type,heading',
                'nullable',
                'string',
                'regex:/\\A\\d{1,10}(?:\\.\\d{1,2})?\\z/',
                'gt:0',
            ],
            'items.*.line_type' => ['required', Rule::in(['expense', 'deduction', 'heading'])],
            'remarks' => ['sometimes', 'array'],
            'remarks.*' => ['required', 'array:id,text,color'],
            'remarks.*.id' => $remarkIdRules,
            'remarks.*.text' => ['required', 'string', 'max:2000'],
            'remarks.*.color' => ['required', Rule::in(['black', 'red'])],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasItemErrors = collect($validator->errors()->keys())->contains(
                    fn (string $key): bool => $key === 'items' || str_starts_with($key, 'items.'),
                );

                if (! $hasItemErrors && ! collect($this->input('items', []))->contains(
                    fn (array $item): bool => in_array($item['line_type'] ?? null, ['expense', 'deduction'], true),
                )) {
                    $validator->errors()->add('items', 'At least one expense or deduction row is required.');
                }

                if ($validator->errors()->has('project_id')) {
                    return;
                }

                $project = Project::query()->find($this->integer('project_id'));

                if ($project === null) {
                    return;
                }

                $voucher = $this->route('voucher');
                $isExistingVoucherProject = $voucher instanceof Voucher
                    && (int) $voucher->project_id === (int) $project->id;

                if ($project->merged_into_id !== null && ! $isExistingVoucherProject) {
                    $validator->errors()->add('project_id', 'Select an active project.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.amount.regex' => 'Each amount must be positive with no more than two decimal places.',
            'items.*.amount.gt' => 'Each amount must be positive with no more than two decimal places.',
            'items.*.amount.prohibited_if' => 'Description-only rows cannot include an amount.',
            'items.*.line_type.in' => 'Each line must be an expense, deduction, or heading.',
            'items' => 'At least one expense or deduction row is required.',
            'remarks.*.id.exists' => 'The selected remark does not belong to this voucher.',
            'remarks.*.color.in' => 'Remark color must be black or red.',
        ];
    }
}
