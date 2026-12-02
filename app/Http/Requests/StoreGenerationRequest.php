<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public static function goalModeEnabled(): bool
    {
        return filled(config('generator.yandex.api_key')) && filled(config('generator.yandex.folder_id'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'goal' => trim((string) $this->input('goal')),
            // Пустые строки из текстового поля отбрасываем до проверки количества.
            'affirmations' => collect($this->input('affirmations', []))
                ->filter(fn ($a) => is_string($a))
                ->map(fn (string $a) => trim(preg_replace('/\s+/u', ' ', $a)))
                ->filter()
                ->values()
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $modes = self::goalModeEnabled() ? ['affirmations', 'goal'] : ['affirmations'];

        return [
            'mode' => ['required', Rule::in($modes)],
            'goal' => ['exclude_unless:mode,goal', 'required', 'string', 'min:5', 'max:'.config('generator.max_goal_length')],
            'affirmations' => ['exclude_unless:mode,affirmations', 'required', 'array', 'min:1', 'max:'.config('generator.max_affirmations')],
            'affirmations.*' => ['string', 'min:3', 'max:'.config('generator.max_affirmation_length')],
            'background' => ['required', Rule::in(config('generator.backgrounds'))],
            'email' => ['required', 'email', 'max:255'],
            'consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'mode.*' => 'Выберите, как задать текст трека.',
            'goal.required' => 'Напишите цель.',
            'goal.min' => 'Опишите цель чуть подробнее.',
            'goal.max' => 'Цель слишком длинная: не больше :max символов.',
            'affirmations.required' => 'Напишите хотя бы одну аффирмацию.',
            'affirmations.min' => 'Напишите хотя бы одну аффирмацию.',
            'affirmations.max' => 'Не больше :max аффирмаций.',
            'affirmations.*.min' => 'Одна из аффирмаций слишком короткая.',
            'affirmations.*.max' => 'Одна из аффирмаций длиннее :max символов.',
            'background.*' => 'Выберите фон.',
            'email.*' => 'Укажите почту, на которую прислать трек.',
            'consent.accepted' => 'Нужно согласие на обработку персональных данных.',
        ];
    }
}
