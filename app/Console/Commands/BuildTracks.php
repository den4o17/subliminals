<?php

namespace App\Console\Commands;

use App\Audio\TrackBuilder;
use App\Content\TopicRepository;
use App\Content\TrackManifest;
use Illuminate\Console\Command;

class BuildTracks extends Command
{
    protected $signature = 'tracks:build
        {topic? : slug темы; без него собираются все темы}
        {--force : пересобрать, даже если текст и настройки не менялись}
        {--voice-db= : громкость голоса в дБ вместо значения из конфига, например -6 для вычитки озвучки}';

    protected $description = 'Собирает MP3-треки тем: озвучка аффирмаций, сведение с фоном, загрузка на диск';

    public function handle(TopicRepository $topics, TrackManifest $manifest, TrackBuilder $builder): int
    {
        $slug = $this->argument('topic');
        $selected = $slug ? $topics->all()->only([$slug]) : $topics->all();

        if ($selected->isEmpty()) {
            $this->error($slug ? "Тема {$slug} не найдена." : 'Тем нет.');

            return self::FAILURE;
        }

        $voiceDb = $this->option('voice-db') !== null ? (float) $this->option('voice-db') : null;

        foreach ($selected as $topic) {
            $built = $manifest->for($topic->slug);

            foreach ($topic->trackSpecs as $i => $spec) {
                $number = $i + 1;
                $label = "{$topic->slug} #{$number} ({$spec['title']})";
                $hash = $this->hash($topic->affirmations, $spec, $voiceDb);

                if (! $this->option('force') && ($built[$number]['hash'] ?? null) === $hash) {
                    $this->line("  без изменений: {$label}");

                    continue;
                }

                $file = "tracks/{$topic->slug}/{$number}.mp3";
                $duration = $builder->build($topic->affirmations, $spec['background'], $spec['minutes'] * 60, $file, $voiceDb);

                $manifest->put($topic->slug, $number, [
                    'title' => $spec['title'],
                    'file' => $file,
                    'duration' => $duration,
                    'background' => config("audio.backgrounds.{$spec['background']}.name"),
                    'hash' => $hash,
                ]);

                $this->info("  собран: {$label}, ".intdiv($duration, 60).' мин');
            }
        }

        return self::SUCCESS;
    }

    /**
     * Отпечаток всего, от чего зависит звук: изменился - трек пересобирается.
     * Секреты сюда не входят: смена ключа не должна пересобирать все треки.
     */
    private function hash(array $affirmations, array $spec, ?float $voiceDb): string
    {
        return sha1(json_encode([
            $affirmations,
            $spec['background'],
            $spec['minutes'],
            config("audio.backgrounds.{$spec['background']}"),
            $voiceDb ?? config('audio.voice_db'),
            config('audio.background_db'),
            config('audio.pause_seconds'),
            $this->ttsFingerprint(),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function ttsFingerprint(): array
    {
        return [
            'driver' => config('audio.tts.driver'),
            'say_voice' => config('audio.tts.say.voice'),
            'yandex_voice' => config('audio.tts.yandex.voice'),
            'yandex_speed' => config('audio.tts.yandex.speed'),
        ];
    }
}
