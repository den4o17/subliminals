<?php

namespace App\Content;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Тематическая страница с треками. Источник - файл content/topics/{slug}.php.
 */
final readonly class Topic
{
    /**
     * @param  list<string>  $affirmations
     * @param  list<array{title: string, background: string, minutes: int}>  $trackSpecs  что собирать (из файла темы)
     * @param  array<int, array{title: string, file: string, duration: int, background: string}>  $tracks  что уже собрано (из манифеста), по номеру
     * @param  list<string>  $related  slug-и соседних тем
     * @param  string  $updatedAt  дата последней правки файла темы, Y-m-d
     */
    public function __construct(
        public string $slug,
        public int $order,
        public string $name,
        public string $h1,
        public string $title,
        public string $description,
        public string $lead,
        public array $affirmations,
        public array $trackSpecs,
        public array $tracks,
        public string $body,
        public array $related,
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

    /**
     * Треки для плеера: ссылка на файл, ссылка на скачивание, длительность в виде "мм:сс".
     *
     * @return list<array{number: int, title: string, url: string, download_url: string, duration: int, duration_label: string, background: string}>
     */
    public function playableTracks(): array
    {
        $disk = Storage::disk(config('audio.disk'));

        return array_map(fn (array $t, int $number) => [
            'number' => $number,
            'title' => $t['title'],
            'url' => $disk->url($t['file']),
            'download_url' => route('download', [$this->slug, $number]),
            'duration' => $t['duration'],
            'duration_label' => sprintf('%d:%02d', intdiv($t['duration'], 60), $t['duration'] % 60),
            'background' => $t['background'],
        ], array_values($this->tracks), array_keys($this->tracks));
    }

    /**
     * Разметка schema.org для страницы темы: треки как AudioObject с открытым текстом и хлебные крошки.
     *
     * @return list<array<string, mixed>>
     */
    public function structuredData(): array
    {
        $transcript = implode(' ', $this->affirmations);

        $audio = array_map(fn (array $t) => [
            '@context' => 'https://schema.org',
            '@type' => 'AudioObject',
            'name' => "{$this->h1}: {$t['title']}",
            'description' => $this->description,
            'contentUrl' => $t['url'],
            'encodingFormat' => 'audio/mpeg',
            'duration' => sprintf('PT%dM%dS', intdiv($t['duration'], 60), $t['duration'] % 60),
            'inLanguage' => 'ru',
            'transcript' => $transcript,
        ], $this->playableTracks());

        return [...$audio, [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Саблиминалы', 'item' => route('home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $this->name, 'item' => $this->url()],
            ],
        ]];
    }
}
