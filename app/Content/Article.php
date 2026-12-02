<?php

namespace App\Content;

use Illuminate\Support\Str;

/**
 * Справочная страница. Источник - файл content/articles/{slug}.php.
 */
final readonly class Article
{
    public function __construct(
        public string $slug,
        public int $order,
        public string $name,
        public string $h1,
        public string $title,
        public string $description,
        public string $lead,
        public string $body,
        // Показать над текстом список всех треков со ссылками на скачивание.
        public bool $downloads,
        public string $updatedAt,
    ) {}

    public function url(): string
    {
        return route('topic', $this->slug);
    }

    public function bodyHtml(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
