<?php

namespace App\Http\Requests\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class PlayMatchRequest extends FormRequest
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
            'fixture_id' => ['required', 'integer', 'exists:fixtures,id'],
            'home_goals' => ['required', 'integer', 'min:0'],
            'away_goals' => ['required', 'integer', 'min:0'],
            'decided_by_penalty' => ['sometimes', 'boolean'],
            'penalty_winner_team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'goals' => ['array', 'nullable'],
            'goals.*.scorer_id' => ['integer', 'nullable', 'exists:players,id'],
            'goals.*.assist_id' => ['integer', 'nullable', 'exists:players,id'],
            'rates' => ['array', 'nullable'],
            'rates.*.player_id' => ['required', 'integer', 'exists:players,id'],
            'rates.*.rate' => ['required', 'numeric', 'between:0,10'],
        ];
    }

    public function messages(): array
    {
        return [
            'goals.scorer_id.exists' => 'Marcador não existe.',
            'goals.assist_id.exists' => 'Assistente não existe.',
            'rates.player_id.exists' => 'Jogador não existe.',
        ];
    }
}
