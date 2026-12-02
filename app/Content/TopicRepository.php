<?php

namespace App\Content;

use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Читает темы из файлов. Регистрируется синглтоном: файлы разбираются один раз за запрос.
 */
final class TopicRepository
{
    private const REQUIRED = ['order', 'name', 'h1', 'title', 'description', 'lead', 'affirmations', 'body'];

    /** @var Collection<string, Topic>|null */
    private ?Collection $topics = null;

    public function __construct(
        private readonly string $path,
        private readonly TrackManifest $manifest,
    ) {}

    /** @return Collection<string, Topic> по slug, в порядке order */
    public function all(): Collection
    {
        return $this->topics ??= collect(glob($this->path.'/*.php') ?: [])
            ->map(fn (string $file) => $this->load($file))
            ->sortBy('order')
            ->keyBy('slug');
    }

    public function find(string $slug): ?Topic
    {
        return $this->all()->get($slug);
    }

    /**
     * Соседние темы. Slug-и еще не написанных страниц пропускаются,
     * чтобы темы можно было выкладывать партиями.
     *
     * @return Collection<int, Topic>
     */
    public function related(Topic $topic): Collection
    {
        return collect($topic->related)
            ->map(fn (string $slug) => $this->find($slug))
            ->filter()
            ->values();
    }

    private function load(string $file): Topic
    {
        $data = require $file;
        $slug = basename($file, '.php');

        if (! is_array($data)) {
            throw new InvalidArgumentException("Тема {$slug}: файл должен возвращать массив.");
        }

        if ($missing = array_diff(self::REQUIRED, array_keys($data))) {
            throw new InvalidArgumentException("Тема {$slug}: нет полей ".implode(', ', $missing).'.');
        }

        return new Topic(
            slug: $slug,
            order: $data['order'],
            name: $data['name'],
            h1: $data['h1'],
            title: $data['title'],
            description: $data['description'],
            lead: $data['lead'],
            affirmations: array_values($data['affirmations']),
            trackSpecs: array_values($data['tracks'] ?? []),
            tracks: $this->manifest->for($slug),
            body: $data['body'],
            related: array_values($data['related'] ?? []),
            updatedAt: date('Y-m-d', filemtime($file)),
        );
    }
}
