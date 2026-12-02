<?php

namespace App\Audio;

use App\Audio\Contracts\TtsProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Собирает саблиминал: озвучивает аффирмации, склеивает их в петлю с паузами,
 * сводит с фоном и кладет MP3 на диск с треками.
 * Используется и командой tracks:build, и генератором.
 */
final readonly class TrackBuilder
{
    public function __construct(private TtsProvider $tts) {}

    /**
     * @param  list<string>  $affirmations
     * @param  string  $background  ключ из config('audio.backgrounds')
     * @param  string  $diskPath  куда положить MP3 на диске config('audio.disk')
     * @param  float|null  $voiceDb  громкость голоса; null - из конфига
     * @return int фактическая длительность трека в секундах
     */
    public function build(array $affirmations, string $background, int $seconds, string $diskPath, ?float $voiceDb = null): int
    {
        if ($affirmations === []) {
            throw new InvalidArgumentException('Нужна хотя бы одна аффирмация.');
        }

        $bg = config("audio.backgrounds.{$background}")
            ?? throw new InvalidArgumentException("Неизвестный фон: {$background}.");

        $dir = config('audio.tmp').'/'.Str::uuid();
        File::ensureDirectoryExists($dir);

        try {
            $voice = $this->voiceLoop($affirmations, $dir);
            $mp3 = $this->mix($voice, $bg, $seconds, $voiceDb ?? config('audio.voice_db'), $dir);
            $duration = $this->duration($mp3);

            $stream = fopen($mp3, 'r');
            $stored = Storage::disk(config('audio.disk'))->put($diskPath, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (! $stored) {
                throw new RuntimeException("Не удалось сохранить трек на диск: {$diskPath}.");
            }

            return $duration;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Все аффирмации подряд с паузой после каждой - один проход, который потом зацикливается.
     */
    private function voiceLoop(array $affirmations, string $dir): string
    {
        $args = [];
        $filters = [];
        $labels = '';
        $pause = config('audio.pause_seconds');

        foreach (array_values($affirmations) as $i => $text) {
            $wav = "{$dir}/phrase-{$i}.wav";
            $this->tts->synthesize($text, $wav);

            array_push($args, '-i', $wav);
            $filters[] = "[{$i}:a]aresample=44100,apad=pad_dur={$pause}[p{$i}]";
            $labels .= "[p{$i}]";
        }

        $filters[] = $labels.'concat=n='.count($affirmations).':v=0:a=1[out]';
        $out = "{$dir}/voice.wav";

        $this->ffmpeg([...$args, '-filter_complex', implode(';', $filters), '-map', '[out]', '-ac', '1', $out]);

        return $out;
    }

    private function mix(string $voice, array $bg, int $seconds, float $voiceDb, string $dir): string
    {
        $bgInput = isset($bg['lavfi'])
            ? ['-f', 'lavfi', '-i', $bg['lavfi']]
            : ['-stream_loop', '-1', '-i', base_path($bg['file'])];

        $fade = min(config('audio.fade_seconds'), intdiv($seconds, 2));
        $fadeOutAt = $seconds - $fade;
        $bgDb = config('audio.background_db');

        // normalize=0: amix не должен сам приглушать входы, уровни задаем мы.
        $filter = "[0:a]volume={$voiceDb}dB[v];[1:a]volume={$bgDb}dB[b];"
            .'[b][v]amix=inputs=2:duration=longest:normalize=0,'
            ."afade=t=in:d={$fade},afade=t=out:st={$fadeOutAt}:d={$fade}[out]";

        $out = "{$dir}/track.mp3";

        $this->ffmpeg([
            '-stream_loop', '-1', '-i', $voice,
            ...$bgInput,
            '-filter_complex', $filter, '-map', '[out]',
            '-t', (string) $seconds,
            '-ar', '44100', '-ac', (string) config('audio.channels'), '-b:a', config('audio.bitrate'),
            $out,
        ]);

        return $out;
    }

    private function duration(string $file): int
    {
        $result = Process::timeout(60)->run([
            config('audio.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $file,
        ]);

        if ($result->failed()) {
            throw new RuntimeException('ffprobe: '.trim($result->errorOutput()));
        }

        return (int) round((float) trim($result->output()));
    }

    private function ffmpeg(array $args): void
    {
        $result = Process::timeout(900)->run([config('audio.ffmpeg'), '-loglevel', 'error', '-y', ...$args]);

        if ($result->failed()) {
            throw new RuntimeException('ffmpeg: '.trim($result->errorOutput()));
        }
    }
}
