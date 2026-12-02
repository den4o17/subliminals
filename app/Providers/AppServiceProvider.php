<?php

namespace App\Providers;

use App\Audio\Contracts\TtsProvider;
use App\Audio\Tts\SayTts;
use App\Audio\Tts\ToneTts;
use App\Audio\Tts\YandexSpeechKitTts;
use App\Content\ArticleRepository;
use App\Content\TopicRepository;
use App\Content\TrackManifest;
use App\Generator\Contracts\AffirmationWriter;
use App\Generator\YandexGptWriter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TrackManifest::class, fn () => new TrackManifest(base_path('content/tracks.json')));

        $this->app->singleton(TopicRepository::class, fn ($app) => new TopicRepository(
            base_path('content/topics'),
            $app->make(TrackManifest::class),
        ));

        $this->app->singleton(ArticleRepository::class, fn () => new ArticleRepository(base_path('content/articles')));

        $this->app->bind(AffirmationWriter::class, fn () => new YandexGptWriter(
            (string) config('generator.yandex.api_key'),
            (string) config('generator.yandex.folder_id'),
            config('generator.yandex.model'),
            config('generator.yandex.url'),
        ));

        $this->app->bind(TtsProvider::class, fn () => match (config('audio.tts.driver')) {
            'say' => new SayTts(config('audio.tts.say.voice')),
            'tone' => new ToneTts(config('audio.ffmpeg')),
            'yandex' => new YandexSpeechKitTts(
                (string) config('audio.tts.yandex.api_key'),
                (string) config('audio.tts.yandex.folder_id'),
                (string) config('audio.tts.yandex.voice'),
                (float) config('audio.tts.yandex.speed'),
                (string) config('audio.tts.yandex.url'),
                config('audio.ffmpeg'),
            ),
            default => throw new InvalidArgumentException('Неизвестный TTS_DRIVER: '.config('audio.tts.driver')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
