<?php

namespace App\Generator;

/**
 * Проверяет текст по стоп-словам из config('generator.blocked').
 */
final class TextFilter
{
    /**
     * @return array{category: string, label: string}|null первая запрещенная тема или null, если текст чистый
     */
    public function check(string ...$texts): ?array
    {
        $text = str_replace('ё', 'е', mb_strtolower(implode("\n", $texts)));

        foreach (config('generator.blocked') as $category => $rule) {
            foreach ($rule['patterns'] as $pattern) {
                if (preg_match('/'.$pattern.'/u', $text)) {
                    return ['category' => $category, 'label' => $rule['label']];
                }
            }
        }

        return null;
    }

    /**
     * Сообщение для пользователя о том, почему трек сделать нельзя.
     */
    public function message(array $blocked): string
    {
        if ($blocked['category'] === 'harm') {
            return 'Мы не делаем треки про причинение вреда себе или другим людям. Если вам сейчас тяжело, пожалуйста, поговорите с близким человеком или обратитесь к врачу или психологу.';
        }

        return "Мы не делаем треки на тему \"{$blocked['label']}\": такие обещания не соответствуют действительности. Переформулируйте цель так, чтобы она касалась ваших поступков и состояния.";
    }
}
