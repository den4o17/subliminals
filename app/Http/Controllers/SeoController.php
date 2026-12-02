<?php

namespace App\Http\Controllers;

use App\Content\ArticleRepository;
use App\Content\TopicRepository;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    /**
     * Главная, генератор, все темы и справочные статьи. Страницы результатов генерации сюда не попадают.
     */
    public function sitemap(TopicRepository $topics, ArticleRepository $articles): Response
    {
        $pages = [
            ['loc' => route('home'), 'lastmod' => null],
            ['loc' => route('generator'), 'lastmod' => null],
        ];

        foreach ([...$topics->all(), ...$articles->all()] as $page) {
            $pages[] = ['loc' => $page->url(), 'lastmod' => $page->updatedAt];
        }

        return response()
            ->view('seo.sitemap', ['pages' => $pages])
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }

    /**
     * Индексируется только боевой сайт: копия на тестовом домене не должна попасть в поиск.
     */
    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /download/', 'Disallow: /t/', '', 'Sitemap: '.route('sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
