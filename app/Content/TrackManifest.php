<?php

namespace App\Content;

/**
 * Список собранных треков: content/tracks.json. Страницы показывают только то,
 * что есть в манифесте, поэтому тему с описанными, но еще не собранными треками
 * можно спокойно выкладывать. Файл коммитится вместе с контентом.
 *
 * Формат: { "slug": { "1": { title, file, duration, background, hash } } }
 */
final class TrackManifest
{
    private ?array $data = null;

    public function __construct(private readonly string $path) {}

    /** @return array<int, array{title: string, file: string, duration: int, background: string, hash: string}> по номеру трека */
    public function for(string $slug): array
    {
        $tracks = $this->all()[$slug] ?? [];
        ksort($tracks, SORT_NUMERIC);

        return $tracks;
    }

    public function put(string $slug, int $number, array $entry): void
    {
        $this->all();
        $this->data[$slug][$number] = $entry;
        ksort($this->data);

        file_put_contents(
            $this->path,
            json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n",
            LOCK_EX,
        );
    }

    private function all(): array
    {
        return $this->data ??= is_file($this->path)
            ? json_decode(file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR)
            : [];
    }
}
