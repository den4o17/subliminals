<?php

namespace App\Audio\Tts;

use App\Audio\Contracts\TtsProvider;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Заглушка: вместо фразы - сигнал, длина которого зависит от длины текста.
 * Нужна тестам и машинам, где нет синтеза речи.
 */
final readonly class ToneTts implements TtsProvider
{
    public function __construct(private string $ffmpeg) {}

    public function synthesize(string $text, string $wavPath): void
    {
        $seconds = max(0.3, min(5, mb_strlen($text) * 0.06));

        $result = Process::timeout(60)->run([
            $this->ffmpeg, '-loglevel', 'error', '-y',
            '-f', 'lavfi', '-i', "sine=frequency=330:duration={$seconds}",
            '-ar', '22050', '-ac', '1', $wavPath,
        ]);

        if ($result->failed()) {
            throw new RuntimeException('Не удалось создать сигнал: '.trim($result->errorOutput()));
        }
    }
}
