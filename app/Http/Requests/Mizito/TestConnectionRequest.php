<?php

namespace App\Http\Requests\Mizito;

use Illuminate\Foundation\Http\FormRequest;

class TestConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['mizito_token' => ['nullable', 'string', 'max:4096', 'regex:/\A[\x21-\x7e]+\z/']];
    }

    public function messages(): array
    {
        return ['mizito_token.*' => 'توکن میزیتو معتبر نیست. فقط مقدار توکن را وارد کنید.'];
    }
}
