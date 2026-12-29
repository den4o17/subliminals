<?php

namespace Tests\Feature;

use App\Content\ArticleRepository;
use App\Content\TopicRepository;
use App\Content\TrackManifest;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class PagesTest extends TestCase
{
    public function test_home_lists_topics(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Деньги и богатство')
            ->assertSee(route('topic', 'sabliminal-na-dengi'));
    }

    public function test_topic_page_shows_content_and_disclaimer(): void
    {
        $this->get('/sabliminal-na-dengi')
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Саблиминал на деньги - слушать онлайн')
            ->assertSee('Мой доход растет каждый месяц.')
            ->assertSee('<h2>Как слушать</h2>', false)
            ->assertSee('Это не медицинская услуга');
    }

    public function test_unknown_topic_is_404(): void
    {
        $this->get('/net-takoj-temy')->assertNotFound();
    }

    public function test_related_skips_topics_that_are_not_written_yet(): void
    {
        $topics = $this->fixtureTopics();

        $related = $topics->related($topics->find('first'));

        $this->assertSame(['second'], $related->pluck('slug')->all());
    }

    public function test_topic_file_without_required_fields_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TopicRepository(base_path('tests/fixtures/broken-topics'), new TrackManifest('/nonexistent.json')))->all();
    }

    private function fixtureTopics(): TopicRepository
    {
        return new TopicRepository(base_path('tests/fixtures/topics'), new TrackManifest(base_path('tests/fixtures/tracks.json')));
    }

    private function useFixtureTopics(): void
    {
        $this->app->instance(TopicRepository::class, $this->fixtureTopics());
        $this->app->instance(ArticleRepository::class, new ArticleRepository(base_path('tests/fixtures/articles')));
        Storage::fake('public');
        Storage::disk('public')->put('tracks/first/1.mp3', 'mp3-bytes');
    }

    public function test_topic_with_tracks_renders_player_data_and_audio_fallback(): void
    {
        $this->useFixtureTopics();

        $response = $this->get('/first')->assertOk();

        $response->assertSee('data-player', false)
            ->assertSee('<audio controls', false)
            ->assertSee(route('download', ['first', 1]))
            ->assertSee('2:05');

        preg_match('/data-tracks="([^"]+)"/', $response->getContent(), $m);
        $tracks = json_decode(html_entity_decode($m[1]), true);

        $this->assertCount(2, $tracks);
        $this->assertSame('Короткий', $tracks[0]['title']);
        $this->assertSame(Storage::disk('public')->url('tracks/first/1.mp3'), $tracks[0]['url']);
    }

    public function test_download_sends_track_as_named_attachment(): void
    {
        $this->useFixtureTopics();

        $response = $this->get('/download/first/1')->assertOk();

        $response->assertHeader('Content-Disposition', 'attachment; filename=first-1.mp3');
        $this->assertSame('mp3-bytes', $response->streamedContent());
    }

    public function test_download_of_missing_track_or_file_is_404(): void
    {
        $this->useFixtureTopics();

        $this->get('/download/first/2')->assertNotFound(); // трек описан, файла нет
        $this->get('/download/first/3')->assertNotFound(); // такого номера нет
        $this->get('/download/missing/1')->assertNotFound();
        $this->get('/download/first/0')->assertNotFound();
    }

    public function test_tracks_missing_from_manifest_are_not_shown(): void
    {
        $this->useFixtureTopics();

        // У темы second трек не собран: плеера нет, страница жива.
        $this->get('/second')->assertOk()->assertDontSee('data-player', false)->assertSee('Треки для этой темы готовятся');
        $this->get('/download/second/1')->assertNotFound();
    }

    public function test_home_player_has_one_track_per_topic_with_built_tracks(): void
    {
        $this->useFixtureTopics();

        $response = $this->get('/')->assertOk();

        preg_match('/data-tracks="([^"]+)"/', $response->getContent(), $m);
        $tracks = json_decode(html_entity_decode($m[1]), true);

        // У first два собранных трека, у second ни одного: в плеере один трек, названный по теме.
        $this->assertCount(1, $tracks);
        $this->assertSame('first', $tracks[0]['title']);
        $this->assertSame('first', $tracks[0]['topic']);
        $this->assertSame(1, $tracks[0]['number']);
        $this->assertSame(route('download', ['first', 1]), $tracks[0]['download_url']);
    }

    public function test_sitemap_lists_home_generator_topics_and_articles(): void
    {
        $this->useFixtureTopics();

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8');

        $xml = simplexml_load_string($response->getContent());
        $locs = array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false));

        $this->assertSame([route('home'), route('generator'), route('topic', 'first'), route('topic', 'second'), route('topic', 'guide')], $locs);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $xml->url[2]->lastmod);
    }

    public function test_robots_blocks_everything_outside_production(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap');
    }

    public function test_robots_in_production_allows_indexing_and_points_to_sitemap(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $body = $this->get('/robots.txt')->assertOk()->getContent();

        $this->assertSame("User-agent: *\nDisallow: /download/\nDisallow: /t/\n\nSitemap: ".route('sitemap')."\n", $body);
    }

    public function test_topic_page_has_audio_markup_with_open_transcript(): void
    {
        $this->useFixtureTopics();

        $html = $this->get('/first')->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
        $items = array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $m[1]);

        $this->assertSame(['AudioObject', 'AudioObject', 'BreadcrumbList'], array_column($items, '@type'));
        $this->assertSame('PT2M5S', $items[0]['duration']);
        $this->assertSame(Storage::disk('public')->url('tracks/first/1.mp3'), $items[0]['contentUrl']);
        $this->assertSame('a', $items[0]['transcript']);
        $this->assertSame(route('topic', 'first'), $items[2]['itemListElement'][1]['item']);
    }

    public function test_metrika_counter_and_verification_appear_only_when_configured(): void
    {
        $this->get('/')->assertDontSee('mc.yandex.ru')->assertDontSee('yandex-verification');

        config(['services.metrika.id' => '12345678', 'services.yandex_verification' => 'abc123']);

        $this->get('/')
            ->assertSee('ym(12345678, "init"', false)
            ->assertSee('<meta name="metrika-id" content="12345678">', false)
            ->assertSee('<meta name="yandex-verification" content="abc123">', false);
    }

    public function test_404_page_is_in_russian_with_site_layout(): void
    {
        $this->get('/net-takoj-temy')->assertNotFound()->assertSee('Такой страницы нет')->assertSee('Это не медицинская услуга');
    }

    public function test_article_page_renders_markdown_and_download_list(): void
    {
        $this->useFixtureTopics();

        $this->get('/guide')
            ->assertOk()
            ->assertSee('Справка о треках')
            ->assertSee('<h2>Раздел</h2>', false)
            ->assertSee('<a href="/first">ссылкой</a>', false)
            ->assertSee('<ol>', false)
            // У first два собранных трека, у second ни одного.
            ->assertSee(route('download', ['first', 1]))
            ->assertSee(route('download', ['first', 2]))
            ->assertSee('data-goal="track_download" data-goal-topic="first" data-goal-track="2"', false)
            ->assertDontSee(route('download', ['second', 1]));
    }

    public function test_articles_are_linked_from_home_footer_and_topic(): void
    {
        $this->useFixtureTopics();

        $this->get('/')->assertSee('Полезное')->assertSee(route('topic', 'guide'));
        $this->get('/first')->assertSee(route('topic', 'guide'));
    }

    public function test_every_real_page_renders_and_internal_links_resolve(): void
    {
        $slugs = [
            ...app(TopicRepository::class)->all()->keys(),
            ...app(ArticleRepository::class)->all()->keys(),
        ];

        $this->assertCount(18, $slugs, '14 тем и 4 справочные страницы');

        foreach ($slugs as $slug) {
            $html = $this->get("/{$slug}")->assertOk()->getContent();

            // Ссылки из Markdown вида href="/..." должны вести на существующие страницы.
            preg_match_all('#href="/([a-z0-9-]+)"#', $html, $m);
            foreach (array_unique($m[1]) as $target) {
                $this->assertTrue($target === 'generator' || in_array($target, $slugs, true), "{$slug}: битая ссылка /{$target}");
            }
        }
    }

    public function test_every_related_slug_points_to_an_existing_topic(): void
    {
        $topics = app(TopicRepository::class);

        foreach ($topics->all() as $topic) {
            foreach ($topic->related as $slug) {
                $this->assertNotNull($topics->find($slug), "{$topic->slug}: нет темы {$slug}");
            }
        }
    }
}
