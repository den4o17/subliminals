<?php

namespace App\Audio\Tts;

use App\Audio\Contracts\TtsProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Yandex SpeechKit: боевой синтез речи для сервера.
 * Возвращает сырой PCM, поэтому переводим его в WAV через ffmpeg.
 */
final readonly class YandexSpeechKitTts implements TtsProvider
{
    public function __construct(
        private string $apiKey,
        private string $folderId,
        private string $voice,
        private float $speed,
        private string $url,
        private string $ffmpeg,
    ) {}

    public function synthesize(string $text, string $wavPath): void
    {
        if ($this->apiKey === '' || $this->folderId === '') {
            throw new RuntimeException('Не заданы YANDEX_API_KEY и YANDEX_FOLDER_ID для озвучки.');
        }

        $response = Http::withHeaders(['Authorization' => "Api-Key {$this->apiKey}"])
            ->timeout(60)
            ->retry(2, 1000, throw: false)
            ->asForm()
            ->post($this->url, [
                'text' => $text,
                'lang' => 'ru-RU',
                'voice' => $this->voice,
                'speed' => (string) $this->speed,
                'format' => 'lpcm',
                'sampleRateHertz' => '48000',
                'folderId' => $this->folderId,
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Yandex SpeechKit ответил {$response->status()}: ".mb_substr($response->body(), 0, 300));
        }

        if ($response->body() === '') {
            throw new RuntimeException('Yandex SpeechKit вернул пустой ответ.');
        }

        $pcm = $wavPath.'.pcm';

        try {
            File::put($pcm, $response->body());

            $result = Process::timeout(60)->run([
                $this->ffmpeg, '-loglevel', 'error', '-y',
                '-f', 's16le', '-ar', '48000', '-ac', '1', '-i', $pcm,
                '-ar', '22050', '-ac', '1', $wavPath,
            ]);

            if ($result->failed() || ! is_file($wavPath)) {
                throw new RuntimeException('Не удалось перевести озвучку в WAV: '.trim($result->errorOutput()));
            }
        } finally {
            File::delete($pcm);
        }
    }
}
