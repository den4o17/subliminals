<?php

namespace Tests\Feature;

use App\Audio\Tts\YandexSpeechKitTts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

/**
 * Проверяем запрос к SpeechKit и настоящий WAV на выходе: конвейеру нужен файл, а не просто ответ.
 */
class YandexSpeechKitTtsTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (Process::run([config('audio.ffmpeg'), '-version'])->failed()) {
            $this->markTestSkipped('ffmpeg не установлен.');
        }

        $this->dir = storage_path('framework/testing/tts-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_sends_text_to_speechkit_and_writes_wav(): void
    {
        // 0,2 секунды тишины в формате, который возвращает SpeechKit: 48 кГц, 16 бит, моно.
        Http::fake(['*' => Http::response(str_repeat(pack('v', 0), 9600))]);
        $wav = $this->dir.'/phrase.wav';

        $this->provider()->synthesize('Я чувствую уверенность.', $wav);

        $this->assertFileExists($wav);
        $this->assertSame('RIFF', file_get_contents($wav, length: 4));
        $this->assertSame('22050', $this->probe($wav, 'sample_rate'));
        $this->assertSame('1', $this->probe($wav, 'channels'));
        $this->assertFileDoesNotExist($wav.'.pcm');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tts.example/synthesize'
            && $request->hasHeader('Authorization', 'Api-Key test-key')
            && $request['text'] === 'Я чувствую уверенность.'
            && $request['lang'] === 'ru-RU'
            && $request['voice'] === 'alena'
            && $request['speed'] === '0.9'
            && $request['format'] === 'lpcm'
            && $request['sampleRateHertz'] === '48000'
            && $request['folderId'] === 'test-folder');
    }

    public function test_http_error_is_reported(): void
    {
        Http::fake(['*' => Http::response('{"error":"unauthorized"}', 401)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Yandex SpeechKit ответил 401');

        $this->provider()->synthesize('Фраза.', $this->dir.'/phrase.wav');
    }

    public function test_empty_response_is_rejected(): void
    {
        Http::fake(['*' => Http::response('')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('пустой ответ');

        $this->provider()->synthesize('Фраза.', $this->dir.'/phrase.wav');
    }

    public function test_missing_credentials_are_reported(): void
    {
        $tts = new YandexSpeechKitTts('', '', 'alena', 0.9, 'https://tts.example/synthesize', config('audio.ffmpeg'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('YANDEX_API_KEY');

        $tts->synthesize('Фраза.', $this->dir.'/phrase.wav');
    }

    private function provider(): YandexSpeechKitTts
    {
        return new YandexSpeechKitTts('test-key', 'test-folder', 'alena', 0.9, 'https://tts.example/synthesize', config('audio.ffmpeg'));
    }

    private function probe(string $file, string $entry): string
    {
        return trim(Process::run([
            config('audio.ffprobe'), '-v', 'error', '-select_streams', 'a:0', '-show_entries', "stream={$entry}", '-of', 'csv=p=0', $file,
        ])->output());
    }
}
