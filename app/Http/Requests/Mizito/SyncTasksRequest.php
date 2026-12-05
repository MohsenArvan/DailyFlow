<?php

namespace App\Http\Requests\Mizito;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'source_project_id' => ['required', 'string', 'max:100'],
            'local_project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')
                ->where('user_id', $this->user()->id)->withoutTrashed()],
        ];
    }

    public function messages(): array
    {
        return [
            'source_project_id.*' => 'یک پروژه از میزیتو انتخاب کنید.',
            'local_project_id.*' => 'پروژهٔ مقصد در DailyFlow در دسترس نیست.',
        ];
    }
}
