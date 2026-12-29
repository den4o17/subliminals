<?php

namespace Tests\Feature;

use App\Audio\TrackBuilder;
use App\Content\TopicRepository;
use App\Generator\Contracts\AffirmationWriter;
use App\Generator\GoalRefused;
use App\Generator\TextFilter;
use App\Generator\YandexGptWriter;
use App\Jobs\GenerateTrack;
use App\Mail\TrackReady;
use App\Models\Generation;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GeneratorTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = storage_path('framework/testing/gen-tmp-'.uniqid());
        config([
            'audio.tts.driver' => 'tone',
            'audio.disk' => 'public',
            'audio.tmp' => $this->tmp,
            'generator.yandex.api_key' => 'test-key',
            'generator.yandex.folder_id' => 'test-folder',
        ]);
        Storage::fake('public');
        Queue::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);

        parent::tearDown();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'mode' => 'affirmations',
            'affirmations' => ['Я спокойно выступаю перед людьми.', '  ', 'Я верю в себя.'],
            'background' => 'pink',
            'email' => 'User@Example.com ',
            'consent' => true,
        ], $override);
    }

    private function generation(array $override = []): Generation
    {
        return Generation::create(array_merge([
            'token' => str_repeat('a', 40),
            'email' => 'user@example.com',
            'mode' => 'affirmations',
            'affirmations' => ['Я верю в себя.'],
            'background' => 'pink',
            'status' => Generation::QUEUED,
            'ip' => '127.0.0.1',
        ], $override));
    }

    private function runJob(Generation $generation): Generation
    {
        (new GenerateTrack($generation))->handle(app(TrackBuilder::class), app(AffirmationWriter::class), app(TextFilter::class));

        return $generation->fresh();
    }

    private function fakeWriter(array|\Throwable $result): void
    {
        $this->app->instance(AffirmationWriter::class, new class($result) implements AffirmationWriter
        {
            public function __construct(private array|\Throwable $result) {}

            public function write(string $goal): array
            {
                return $this->result instanceof \Throwable ? throw $this->result : $this->result;
            }
        });
    }

    // --- форма ---

    public function test_page_is_indexable_and_passes_config_to_form(): void
    {
        $html = $this->get('/generator')->assertOk()->assertDontSee('noindex')->getContent();

        preg_match('/data-config="([^"]+)"/', $html, $m);
        $config = json_decode(html_entity_decode($m[1]), true);

        $this->assertTrue($config['goalEnabled']);
        $this->assertSame(['pink', 'brown', 'white'], array_column($config['backgrounds'], 'key'));
        $this->assertSame(20, $config['maxAffirmations']);
    }

    public function test_goal_mode_is_off_without_yandex_key(): void
    {
        config(['generator.yandex.api_key' => null]);

        $this->get('/generator')->assertSee('&quot;goalEnabled&quot;:false', false);
        $this->postJson('/generator', $this->payload(['mode' => 'goal', 'goal' => 'Хочу спокойно выступать']))
            ->assertStatus(422)->assertJsonValidationErrors('mode');
    }

    public function test_valid_request_creates_generation_and_queues_job(): void
    {
        $response = $this->postJson('/generator', $this->payload())->assertCreated();

        $generation = Generation::sole();
        $this->assertSame('user@example.com', $generation->email);
        $this->assertSame(['Я спокойно выступаю перед людьми.', 'Я верю в себя.'], $generation->affirmations);
        $this->assertSame(Generation::QUEUED, $generation->status);
        $this->assertSame(40, strlen($generation->token));
        $response->assertExactJson(['url' => route('generation.show', $generation)]);

        Queue::assertPushed(GenerateTrack::class, fn ($job) => $job->generation->is($generation));
    }

    public function test_goal_request_stores_goal_without_affirmations(): void
    {
        $this->postJson('/generator', $this->payload(['mode' => 'goal', 'goal' => ' Хочу спокойно выступать на совещаниях ', 'affirmations' => []]))
            ->assertCreated();

        $generation = Generation::sole();
        $this->assertSame('Хочу спокойно выступать на совещаниях', $generation->goal);
        $this->assertNull($generation->affirmations);
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_request_is_rejected(array $override, string $field): void
    {
        $this->postJson('/generator', $this->payload($override))->assertStatus(422)->assertJsonValidationErrors($field);

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
    }

    public static function invalidPayloads(): array
    {
        return [
            'нет согласия' => [['consent' => false], 'consent'],
            'плохая почта' => [['email' => 'not-an-email'], 'email'],
            'пустой список' => [['affirmations' => ['', '   ']], 'affirmations'],
            '21 аффирмация' => [['affirmations' => array_fill(0, 21, 'Я верю в себя.')], 'affirmations'],
            'слишком длинная фраза' => [['affirmations' => [str_repeat('я ', 80)]], 'affirmations.0'],
            'неизвестный фон' => [['background' => 'rain'], 'background'],
            'пустая цель' => [['mode' => 'goal', 'goal' => ''], 'goal'],
            'неизвестный режим' => [['mode' => 'other'], 'mode'],
        ];
    }

    // --- фильтр тем ---

    #[DataProvider('blockedTexts')]
    public function test_blocked_topics_are_rejected_with_explanation(string $text, string $category): void
    {
        $this->assertSame($category, app(TextFilter::class)->check($text)['category'] ?? null, $text);

        $this->postJson('/generator', $this->payload(['affirmations' => ['Я верю в себя.', $text]]))
            ->assertStatus(422)->assertJsonValidationErrors('affirmations');
        $this->postJson('/generator', $this->payload(['mode' => 'goal', 'goal' => $text]))
            ->assertStatus(422)->assertJsonValidationErrors('goal');

        $this->assertSame(0, Generation::count());
    }

    public static function blockedTexts(): array
    {
        return [
            ['Я полностью излечиваюсь от болезни.', 'health'],
            ['Моё здоровье идеально.', 'health'],
            ['У меня стопроцентное зрение.', 'health'],
            ['Рак отступает.', 'health'],
            ['Я становлюсь выше на десять сантиметров.', 'body'],
            ['Цвет моих глаз становится голубым.', 'body'],
            ['Форма моего носа меняется.', 'body'],
            ['Я худею на пять килограмм.', 'weight'],
            ['Я легко сбрасываю лишний вес.', 'weight'],
            ['Мой бывший возвращается.', 'other_person'],
            ['Он думает обо мне каждый день.', 'other_person'],
            ['Саша влюбляется в меня.', 'other_person'],
            ['Хочу отомстить соседу.', 'harm'],
            ['Я хочу умереть.', 'harm'],
        ];
    }

    public function test_harm_message_points_to_help_instead_of_rephrasing(): void
    {
        $message = $this->postJson('/generator', $this->payload(['affirmations' => ['Я хочу умереть.']]))
            ->json('errors.affirmations.0');

        $this->assertStringContainsString('психолог', $message);
        $this->assertStringNotContainsString('Переформулируйте', $message);
    }

    #[DataProvider('allowedTexts')]
    public function test_ordinary_texts_pass_the_filter(string $text): void
    {
        $this->assertNull(app(TextFilter::class)->check($text), $text);
    }

    public static function allowedTexts(): array
    {
        return [
            ['Я сохраняю достоинство под давлением.'],
            ['Мой доход растет каждый месяц.'],
            ['Я расту в своем деле.'],
            ['Я спокойно ем и не тороплюсь.'],
            ['Мне нравится мое отражение в зеркале.'],
            ['Я доверяю близкому человеку.'],
            ['Я открываю глаза и улыбаюсь новому дню.'],
            ['Хочу увереннее выступать на работе.'],
            ['Я благодарю свое тело за его работу.'],
            ['Я засыпаю легко.'],
        ];
    }

    public function test_filter_does_not_block_our_own_published_affirmations(): void
    {
        $filter = app(TextFilter::class);

        foreach (app(TopicRepository::class)->all() as $topic) {
            foreach ($topic->affirmations as $affirmation) {
                $this->assertNull($filter->check($affirmation), "{$topic->slug}: {$affirmation}");
            }
        }
    }

    // --- лимиты ---

    public function test_one_track_per_day_per_email_ignoring_case(): void
    {
        $this->postJson('/generator', $this->payload())->assertCreated();

        $this->postJson('/generator', $this->payload(['email' => 'USER@example.com']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertSame(1, Generation::count());
    }

    public function test_failed_and_old_generations_do_not_count_towards_limit(): void
    {
        $this->generation(['token' => str_repeat('b', 40), 'status' => Generation::FAILED]);
        $old = $this->generation(['token' => str_repeat('c', 40), 'status' => Generation::DONE]);
        $old->forceFill(['created_at' => now()->subHours(25)])->save();

        $this->postJson('/generator', $this->payload())->assertCreated();
    }

    public function test_ip_limit_applies_across_emails(): void
    {
        config(['generator.per_ip_per_day' => 2]);

        $this->postJson('/generator', $this->payload(['email' => 'a@example.com']))->assertCreated();
        $this->postJson('/generator', $this->payload(['email' => 'b@example.com']))->assertCreated();
        $this->postJson('/generator', $this->payload(['email' => 'c@example.com']))
            ->assertStatus(422)->assertJsonValidationErrors('form');
    }

    // --- задача очереди ---

    public function test_job_builds_track_marks_done_and_sends_email(): void
    {
        $this->skipWithoutFfmpeg();
        config(['generator.minutes' => 1]);

        $generation = $this->runJob($this->generation());

        $this->assertSame(Generation::DONE, $generation->status);
        $this->assertSame("generated/{$generation->token}.mp3", $generation->file);
        $this->assertSame(60, $generation->duration);
        Storage::disk('public')->assertExists($generation->file);

        Mail::assertSent(TrackReady::class, fn (TrackReady $mail) => $mail->hasTo('user@example.com')
            && str_contains($mail->render(), route('generation.show', $generation)));
    }

    public function test_job_in_goal_mode_saves_affirmations_written_by_model(): void
    {
        $this->skipWithoutFfmpeg();
        config(['generator.minutes' => 1]);
        $this->fakeWriter(['Я говорю спокойно.', 'Я готовлюсь заранее.']);

        $generation = $this->runJob($this->generation(['mode' => 'goal', 'goal' => 'Спокойно выступать', 'affirmations' => null]));

        $this->assertSame(Generation::DONE, $generation->status);
        $this->assertSame(['Я говорю спокойно.', 'Я готовлюсь заранее.'], $generation->affirmations);
    }

    public function test_job_fails_with_user_message_when_model_refuses(): void
    {
        $this->fakeWriter(new GoalRefused('На такую цель мы трек не делаем.'));

        $generation = $this->runJob($this->generation(['mode' => 'goal', 'goal' => 'Что-то', 'affirmations' => null]));

        $this->assertSame(Generation::FAILED, $generation->status);
        $this->assertSame('На такую цель мы трек не делаем.', $generation->error);
        Mail::assertNothingSent();
    }

    public function test_job_rejects_blocked_affirmations_written_by_model(): void
    {
        $this->fakeWriter(['Я верю в себя.', 'Мой бывший возвращается ко мне.']);

        $generation = $this->runJob($this->generation(['mode' => 'goal', 'goal' => 'Быть счастливее', 'affirmations' => null]));

        $this->assertSame(Generation::FAILED, $generation->status);
        $this->assertStringContainsString('воздействие на другого человека', $generation->error);
        $this->assertNull($generation->file);
    }

    public function test_job_hides_technical_errors_from_user(): void
    {
        $this->fakeWriter(new RuntimeException('YandexGPT ответил 500: secret details'));

        $generation = $this->runJob($this->generation(['mode' => 'goal', 'goal' => 'Что-то', 'affirmations' => null]));

        $this->assertSame(Generation::FAILED, $generation->status);
        $this->assertStringNotContainsString('secret', $generation->error);
        $this->assertStringContainsString('не засчитана', $generation->error);
    }

    // --- YandexGPT ---

    public function test_writer_sends_goal_and_parses_fenced_json(): void
    {
        Http::fake(['llm.api.cloud.yandex.net/*' => Http::response(['result' => ['alternatives' => [['message' => [
            'text' => "```json\n".json_encode(['refused' => false, 'affirmations' => array_map(fn ($i) => "Я делаю шаг номер {$i}.", range(1, 20))], JSON_UNESCAPED_UNICODE)."\n```",
        ]]]]])]);

        $affirmations = app(AffirmationWriter::class)->write('Спокойно выступать');

        $this->assertInstanceOf(YandexGptWriter::class, app(AffirmationWriter::class));
        $this->assertCount(20, $affirmations);
        $this->assertSame('Я делаю шаг номер 1.', $affirmations[0]);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Api-Key test-key')
            && $request->hasHeader('x-folder-id', 'test-folder')
            && $request['modelUri'] === 'gpt://test-folder/yandexgpt/latest'
            && $request['messages'][1]['text'] === 'Цель: Спокойно выступать');
    }

    public function test_writer_drops_gendered_phrases_and_normalizes_yo(): void
    {
        $neutral = array_map(fn ($i) => "Я делаю шаг номер {$i}.", range(1, 9));
        $answer = ['refused' => false, 'affirmations' => [
            'Я спокоен во время выступлений.', 'Я готова к вопросам.', 'Я уверен в своих знаниях.', 'Я сам отвечаю за результат.',
            'Я чётко излагаю свои мысли.', ...$neutral,
        ]];
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]]]])]);

        $affirmations = app(AffirmationWriter::class)->write('Спокойно выступать');

        $this->assertSame(['Я четко излагаю свои мысли.', ...$neutral], $affirmations);
    }

    public function test_writer_turns_model_refusal_into_goal_refused(): void
    {
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => '{"refused": true, "affirmations": []}']]]]])]);

        $this->expectException(GoalRefused::class);

        app(AffirmationWriter::class)->write('Вернуть человека');
    }

    #[DataProvider('brokenModelAnswers')]
    public function test_writer_fails_on_unusable_answers(string $text): void
    {
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => $text]]]]])]);

        $this->expectException(RuntimeException::class);

        app(AffirmationWriter::class)->write('Спокойно выступать');
    }

    public static function brokenModelAnswers(): array
    {
        return [
            'не JSON' => ['Вот ваши аффирмации: я молодец'],
            'мало фраз' => ['{"refused": false, "affirmations": ["Я верю в себя."]}'],
            'пустой ответ' => [''],
        ];
    }

    public function test_writer_fails_on_http_error(): void
    {
        Http::fake(['*' => Http::response('unauthorized', 401)]);

        $this->expectException(RuntimeException::class);

        app(AffirmationWriter::class)->write('Спокойно выступать');
    }

    // --- страница результата ---

    public function test_pending_page_polls_status_and_is_not_indexed(): void
    {
        $generation = $this->generation();

        $this->get($generation->url())
            ->assertOk()
            ->assertSee('Собираем ваш трек')
            ->assertSee('noindex')
            ->assertSee('data-poll-url="'.route('generation.status', $generation).'"', false);

        $this->getJson(route('generation.status', $generation))->assertExactJson(['status' => 'queued']);
    }

    public function test_done_page_shows_player_affirmations_and_paywall(): void
    {
        Storage::disk('public')->put('generated/x.mp3', 'mp3');
        $generation = $this->generation(['status' => Generation::DONE, 'file' => 'generated/x.mp3', 'duration' => 600]);

        $this->get($generation->url())
            ->assertOk()
            ->assertSee('Ваш саблиминал готов')
            ->assertSee('data-player', false)
            ->assertSee('Я верю в себя.')
            ->assertSee('data-paywall', false)
            ->assertSee('data-generation-done="'.$generation->token.'"', false)
            ->assertDontSee('data-poll-url', false);

        $this->get(route('generation.download', $generation))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=moj-sabliminal.mp3');
    }

    public function test_failed_page_shows_reason_and_no_download(): void
    {
        $generation = $this->generation(['status' => Generation::FAILED, 'error' => 'Причина для пользователя.']);

        $this->get($generation->url())->assertOk()->assertSee('Причина для пользователя.')->assertDontSee('data-player', false);
        $this->get(route('generation.download', $generation))->assertNotFound();
    }

    public function test_unknown_token_is_404(): void
    {
        $this->get('/t/'.str_repeat('z', 40))->assertNotFound();
        $this->get('/t/short')->assertNotFound();
    }

    // --- замер готовности платить ---

    public function test_paywall_click_is_recorded_once(): void
    {
        $generation = $this->generation(['status' => Generation::DONE]);

        $this->travelTo(now()->startOfMinute());
        $this->postJson(route('generation.paywall', $generation))->assertNoContent();
        $first = $generation->fresh()->paywall_clicked_at;

        $this->travel(5)->minutes();
        $this->postJson(route('generation.paywall', $generation))->assertNoContent();

        $this->assertNotNull($first);
        $this->assertTrue($first->equalTo($generation->fresh()->paywall_clicked_at));
    }

    public function test_lead_is_saved_once_with_consent_and_linked_to_generation(): void
    {
        $generation = $this->generation(['status' => Generation::DONE]);
        $payload = ['email' => 'Lead@Example.com', 'consent' => true, 'token' => $generation->token];

        $this->postJson('/lead', $payload)->assertNoContent();
        $this->postJson('/lead', $payload)->assertNoContent();

        $lead = Lead::sole();
        $this->assertSame('lead@example.com', $lead->email);
        $this->assertSame('paywall', $lead->source);
        $this->assertSame($generation->id, $lead->generation_id);
        $this->assertNotNull($lead->consent_at);
    }

    public function test_lead_requires_consent_and_valid_email(): void
    {
        $this->postJson('/lead', ['email' => 'a@example.com', 'consent' => false])->assertStatus(422)->assertJsonValidationErrors('consent');
        $this->postJson('/lead', ['email' => 'nope', 'consent' => true])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertSame(0, Lead::count());
    }

    public function test_generation_page_does_not_load_metrika_with_secret_token(): void
    {
        config(['services.metrika.id' => '12345678']);
        $generation = $this->generation();

        // На обычных страницах счетчик подключен.
        $this->get('/')->assertOk()->assertSee('mc.yandex.ru');

        // А страница с секретным токеном в адресе - без счетчика.
        $this->get($generation->url())
            ->assertOk()
            ->assertSee('noindex')
            ->assertDontSee('mc.yandex.ru')
            ->assertDontSee('ym(12345678', false);
    }

    // --- очистка ---

    public function test_prune_removes_old_generations_with_files_and_keeps_fresh_ones(): void
    {
        Storage::disk('public')->put('generated/old.mp3', 'x');
        Storage::disk('public')->put('generated/new.mp3', 'x');

        $old = $this->generation(['token' => str_repeat('o', 40), 'status' => Generation::DONE, 'file' => 'generated/old.mp3']);
        $old->forceFill(['created_at' => now()->subDays(31)])->save();
        $new = $this->generation(['token' => str_repeat('n', 40), 'status' => Generation::DONE, 'file' => 'generated/new.mp3']);

        $this->artisan('generations:prune')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($new->fresh());
        Storage::disk('public')->assertMissing('generated/old.mp3');
        Storage::disk('public')->assertExists('generated/new.mp3');
    }

    public function test_prune_removes_leads_older_than_a_year_and_keeps_fresh_ones(): void
    {
        $old = Lead::create([
            'email' => 'old@example.com', 'source' => 'paywall',
            'consent_at' => now()->subDays(366), 'ip' => '127.0.0.1',
        ]);
        $old->forceFill(['created_at' => now()->subDays(366)])->save();
        $fresh = Lead::create([
            'email' => 'fresh@example.com', 'source' => 'paywall',
            'consent_at' => now(), 'ip' => '127.0.0.1',
        ]);

        $this->artisan('generations:prune')
            ->expectsOutput('Удалено лидов: 1')
            ->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($fresh->fresh());
    }

    private function skipWithoutFfmpeg(): void
    {
        if (Process::run([config('audio.ffmpeg'), '-version'])->failed()) {
            $this->markTestSkipped('ffmpeg не установлен.');
        }
    }
}
