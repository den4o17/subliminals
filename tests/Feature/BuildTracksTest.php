<?php

namespace Tests\Feature;

use App\Audio\TrackBuilder;
use App\Content\TopicRepository;
use App\Content\TrackManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Гоняет настоящий ffmpeg: проверяем сам звук, а не то, что команда была вызвана.
 */
class BuildTracksTest extends TestCase
{
    private string $manifestPath = '';

    private string $tmp = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (Process::run([config('audio.ffmpeg'), '-version'])->failed()) {
            $this->markTestSkipped('ffmpeg не установлен.');
        }

        // Своя рабочая папка: тест не должен видеть файлы сборки, идущей параллельно.
        $this->tmp = storage_path('framework/testing/audio-tmp-'.uniqid());
        config(['audio.tts.driver' => 'tone', 'audio.disk' => 'public', 'audio.tmp' => $this->tmp]);
        Storage::fake('public');

        $this->manifestPath = storage_path('framework/testing/tracks-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->manifestPath));

        $manifest = new TrackManifest($this->manifestPath);
        $this->app->instance(TrackManifest::class, $manifest);
        $this->app->instance(TopicRepository::class, new TopicRepository(base_path('tests/fixtures/topics'), $manifest));
    }

    protected function tearDown(): void
    {
        File::delete($this->manifestPath);
        File::deleteDirectory($this->tmp);

        parent::tearDown();
    }

    public function test_builder_produces_mp3_of_requested_length_and_cleans_up(): void
    {
        $duration = app(TrackBuilder::class)->build(['Первая фраза.', 'Вторая фраза подлиннее.'], 'pink', 8, 'tracks/t/1.mp3');

        $this->assertSame(8, $duration);
        Storage::disk('public')->assertExists('tracks/t/1.mp3');
        $this->assertSame('mp3', $this->probe('tracks/t/1.mp3', 'stream=codec_name'));
        $this->assertSame([], File::directories($this->tmp));
    }

    public function test_voice_is_mixed_in_and_quieter_than_background(): void
    {
        $builder = app(TrackBuilder::class);
        config(['audio.fade_seconds' => 0, 'audio.pause_seconds' => 0]);

        $builder->build(['Фраза для проверки громкости голоса.'], 'pink', 6, 'quiet.mp3', -60);
        $builder->build(['Фраза для проверки громкости голоса.'], 'pink', 6, 'default.mp3');
        $builder->build(['Фраза для проверки громкости голоса.'], 'pink', 6, 'loud.mp3', 0);

        $quiet = $this->meanVolume('quiet.mp3');   // практически один фон
        $default = $this->meanVolume('default.mp3');
        $loud = $this->meanVolume('loud.mp3');

        $this->assertGreaterThan($quiet + 3, $loud, 'Голос должен попадать в микс.');
        $this->assertLessThan(1, abs($default - $quiet), 'При громкости из конфига голос не должен перекрывать фон.');
    }

    public function test_unknown_background_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(TrackBuilder::class)->build(['Фраза.'], 'nope', 5, 'x.mp3');
    }

    public function test_command_builds_tracks_writes_manifest_and_skips_unchanged(): void
    {
        $this->artisan('tracks:build', ['topic' => 'first'])
            ->expectsOutputToContain('собран: first #1')
            ->assertSuccessful();

        Storage::disk('public')->assertExists('tracks/first/1.mp3');

        $entry = (new TrackManifest($this->manifestPath))->for('first')[1];
        $this->assertSame('Короткий', $entry['title']);
        $this->assertSame('tracks/first/1.mp3', $entry['file']);
        $this->assertSame('розовый шум', $entry['background']);
        $this->assertSame(60, $entry['duration']);

        $this->artisan('tracks:build', ['topic' => 'first'])->expectsOutputToContain('без изменений')->assertSuccessful();
        $this->artisan('tracks:build', ['topic' => 'first', '--force' => true])->expectsOutputToContain('собран')->assertSuccessful();
    }

    public function test_command_fails_for_unknown_topic(): void
    {
        $this->artisan('tracks:build', ['topic' => 'nope'])->assertFailed();
    }

    public function test_changing_tts_secret_does_not_force_rebuild(): void
    {
        $this->artisan('tracks:build', ['topic' => 'first'])->assertSuccessful();

        config(['audio.tts.yandex.api_key' => 'другой-ключ']);

        $this->artisan('tracks:build', ['topic' => 'first'])
            ->expectsOutputToContain('без изменений')
            ->assertSuccessful();
    }

    public function test_changing_inactive_tts_settings_does_not_force_rebuild(): void
    {
        $this->artisan('tracks:build', ['topic' => 'first'])->assertSuccessful();

        config(['audio.tts.yandex.voice' => 'другой-голос', 'audio.tts.yandex.speed' => 1.4]);

        $this->artisan('tracks:build', ['topic' => 'first'])
            ->expectsOutputToContain('без изменений')
            ->assertSuccessful();
    }

    public function test_changing_mix_settings_forces_rebuild(): void
    {
        $this->artisan('tracks:build', ['topic' => 'first'])->assertSuccessful();

        foreach ([
            ['audio.fade_seconds' => 1],
            ['audio.bitrate' => '128k'],
            ['audio.channels' => 1],
        ] as $change) {
            config($change);

            $this->artisan('tracks:build', ['topic' => 'first'])
                ->expectsOutputToContain('собран: first #1')
                ->assertSuccessful();
        }
    }

    private function probe(string $file, string $entries): string
    {
        return trim(Process::run([
            config('audio.ffprobe'), '-v', 'error', '-select_streams', 'a:0', '-show_entries', $entries, '-of', 'csv=p=0',
            Storage::disk('public')->path($file),
        ])->output());
    }

    private function meanVolume(string $file): float
    {
        $out = Process::run([config('audio.ffmpeg'), '-i', Storage::disk('public')->path($file), '-af', 'volumedetect', '-f', 'null', '-'])->errorOutput();
        preg_match('/mean_volume: (-?[\d.]+) dB/', $out, $m);

        return (float) $m[1];
    }
}
