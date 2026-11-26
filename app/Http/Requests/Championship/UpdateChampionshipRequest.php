<?php

namespace App\Http\Requests\Championship;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChampionshipRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['string', 'required', 'max:255', Rule::unique('championships', 'name')->ignore($this->route('id'))],
            'description' => ['string', 'nullable'],
            'rounds' => ['required', 'integer', 'min:1', 'max:20'],
            'playoffs' => ['boolean', 'required'],
            'playoff_type' => ['nullable', 'required_if:playoffs,true', 'in:final,semifinal'],
        ];
    }
}
