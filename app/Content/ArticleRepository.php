<?php

namespace App\Content;

use Illuminate\Support\Collection;
use InvalidArgumentException;

final class ArticleRepository
{
    private const REQUIRED = ['order', 'name', 'h1', 'title', 'description', 'lead', 'body'];

    /** @var Collection<string, Article>|null */
    private ?Collection $articles = null;

    public function __construct(private readonly string $path) {}

    /** @return Collection<string, Article> по slug, в порядке order */
    public function all(): Collection
    {
        return $this->articles ??= collect(glob($this->path.'/*.php') ?: [])
            ->map(fn (string $file) => $this->load($file))
            ->sortBy('order')
            ->keyBy('slug');
    }

    public function find(string $slug): ?Article
    {
        return $this->all()->get($slug);
    }

    private function load(string $file): Article
    {
        $data = require $file;
        $slug = basename($file, '.php');

        if (! is_array($data) || ($missing = array_diff(self::REQUIRED, array_keys($data)))) {
            throw new InvalidArgumentException("Статья {$slug}: нет полей ".implode(', ', $missing ?? self::REQUIRED).'.');
        }

        return new Article(
            slug: $slug,
            order: $data['order'],
            name: $data['name'],
            h1: $data['h1'],
            title: $data['title'],
            description: $data['description'],
            lead: $data['lead'],
            body: $data['body'],
            downloads: $data['downloads'] ?? false,
            updatedAt: date('Y-m-d', filemtime($file)),
        );
    }
}
