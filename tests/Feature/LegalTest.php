<?php

namespace Tests\Feature;

use App\Content\ArticleRepository;
use App\Content\TopicRepository;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_and_consent_show_operator_details_when_configured(): void
    {
        config(['legal.operator' => 'ИП Иванов Иван Иванович', 'legal.inn' => '770000000000', 'legal.email' => 'privacy@example.com']);

        foreach (['/privacy', '/consent'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('ИП Иванов Иван Иванович')
                ->assertSee('770000000000')
                ->assertSee('privacy@example.com')
                ->assertDontSee('не указан');
        }
    }

    public function test_missing_operator_details_are_flagged_on_the_page(): void
    {
        config(['legal.operator' => null, 'legal.inn' => null, 'legal.email' => null]);

        $this->get('/privacy')->assertOk()->assertSee('оператор не указан')->assertSee('ИНН не указан')->assertSee('почта не указана');
        $this->get('/consent')->assertOk()->assertSee('оператор не указан');
    }

    public function test_policy_states_real_retention_period_and_links_to_consent(): void
    {
        config(['generator.keep_days' => 45]);

        $this->get('/privacy')->assertSee('45 дней')->assertSee(route('consent'));
        $this->get('/consent')->assertSee('45 дней')->assertSee(route('privacy'));
    }

    public function test_generation_records_moment_of_consent(): void
    {
        Queue::fake();
        $this->travelTo(now()->startOfSecond());

        $this->postJson('/generator', [
            'mode' => 'affirmations',
            'affirmations' => ['Я верю в себя.'],
            'background' => 'pink',
            'email' => 'user@example.com',
            'consent' => true,
        ])->assertCreated();

        $this->assertTrue(now()->equalTo(Generation::sole()->consent_at));
    }

    public function test_forms_receive_links_to_both_documents(): void
    {
        $this->get('/generator')
            ->assertSee('&quot;privacyUrl&quot;:&quot;'.str_replace('/', '\/', route('privacy')).'&quot;', false)
            ->assertSee('&quot;consentUrl&quot;:&quot;'.str_replace('/', '\/', route('consent')).'&quot;', false);

        $generation = Generation::create([
            'token' => str_repeat('a', 40), 'email' => 'user@example.com', 'mode' => 'affirmations',
            'affirmations' => ['Я верю в себя.'], 'background' => 'pink', 'status' => Generation::DONE,
            'file' => 'generated/x.mp3', 'duration' => 600,
        ]);

        $this->get($generation->url())->assertSee('privacyUrl')->assertSee('consentUrl');
    }

    public function test_every_page_carries_disclaimer_policy_link_and_cookie_notice(): void
    {
        $urls = [
            '/', '/generator', '/privacy', '/consent', '/net-takoj-stranicy',
            ...app(TopicRepository::class)->all()->keys()->map(fn ($slug) => "/{$slug}"),
            ...app(ArticleRepository::class)->all()->keys()->map(fn ($slug) => "/{$slug}"),
        ];

        $this->assertCount(23, $urls);

        foreach ($urls as $url) {
            $html = $this->get($url)->getContent();

            $this->assertStringContainsString('Это не медицинская услуга', $html, $url);
            $this->assertStringContainsString('href="'.route('privacy').'"', $html, $url);
            $this->assertStringContainsString('data-cookie-notice hidden', $html, $url);
        }
    }
}
