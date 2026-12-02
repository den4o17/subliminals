<?php

namespace App\Http\Controllers;

use App\Audio\TrackDownload;
use App\Content\ArticleRepository;
use App\Content\TopicRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PageController extends Controller
{
    // Сколько тем попадает в плеер на главной: по одному треку от каждой.
    private const FEATURED_TOPICS = 5;

    public function home(TopicRepository $topics, ArticleRepository $articles): View
    {
        $featured = $topics->all()
            ->map(function ($topic) {
                $track = $topic->playableTracks()[0] ?? null;

                return $track ? [...$track, 'title' => $topic->name, 'topic' => $topic->slug] : null;
            })
            ->filter()
            ->take(self::FEATURED_TOPICS)
            ->values()
            ->all();

        return view('pages.home', ['topics' => $topics->all(), 'featured' => $featured, 'articles' => $articles->all()]);
    }

    /**
     * Страница по адресу /{slug}: тема с треками или справочная статья.
     */
    public function show(TopicRepository $topics, ArticleRepository $articles, string $slug): View
    {
        if ($topic = $topics->find($slug)) {
            return view('pages.topic', [
                'topic' => $topic,
                'tracks' => $topic->playableTracks(),
                'related' => $topics->related($topic),
                'howTo' => $articles->find('kak-slushat-sabliminaly'),
            ]);
        }

        $article = $articles->find($slug) ?? abort(404);

        return view('pages.article', [
            'article' => $article,
            'topics' => $topics->all(),
            'others' => $articles->all()->except($slug),
        ]);
    }

    public function download(TopicRepository $topics, string $slug, int $number): StreamedResponse|RedirectResponse
    {
        $track = $topics->find($slug)?->tracks[$number] ?? abort(404);

        return TrackDownload::response($track['file'], "{$slug}-{$number}.mp3");
    }
}
