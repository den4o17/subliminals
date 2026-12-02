<?php

namespace App\Http\Controllers;

use App\Audio\TrackDownload;
use App\Generator\TextFilter;
use App\Http\Requests\StoreGenerationRequest;
use App\Jobs\GenerateTrack;
use App\Models\Generation;
use App\Models\Lead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeneratorController extends Controller
{
    public function index(): View
    {
        return view('pages.generator', ['config' => [
            'storeUrl' => route('generator.store'),
            'goalEnabled' => StoreGenerationRequest::goalModeEnabled(),
            'maxAffirmations' => config('generator.max_affirmations'),
            'maxGoalLength' => config('generator.max_goal_length'),
            'minutes' => config('generator.minutes'),
            'privacyUrl' => route('privacy'),
            'consentUrl' => route('consent'),
            'backgrounds' => array_map(
                fn (string $key) => ['key' => $key, 'name' => config("audio.backgrounds.{$key}.name")],
                config('generator.backgrounds'),
            ),
        ]]);
    }

    public function store(StoreGenerationRequest $request, TextFilter $filter): JsonResponse
    {
        $data = $request->validated();
        $isGoal = $data['mode'] === 'goal';

        $field = $isGoal ? 'goal' : 'affirmations';
        if ($blocked = $filter->check(...($isGoal ? [$data['goal']] : $data['affirmations']))) {
            throw ValidationException::withMessages([$field => $filter->message($blocked)]);
        }

        $this->enforceLimits($data['email'], $request->ip());

        $generation = Generation::create([
            'token' => Str::random(40),
            'email' => $data['email'],
            'mode' => $data['mode'],
            'goal' => $isGoal ? $data['goal'] : null,
            'affirmations' => $isGoal ? null : $data['affirmations'],
            'background' => $data['background'],
            'status' => Generation::QUEUED,
            'ip' => $request->ip(),
            'consent_at' => now(),
        ]);

        GenerateTrack::dispatch($generation);

        return response()->json(['url' => $generation->url()], 201);
    }

    public function show(Generation $generation): View
    {
        $track = null;

        if ($generation->status === Generation::DONE) {
            $track = [
                'number' => 1,
                'title' => 'Ваш трек',
                'url' => Storage::disk(config('audio.disk'))->url($generation->file),
                'download_url' => route('generation.download', $generation),
                'duration' => $generation->duration,
                'duration_label' => sprintf('%d:%02d', intdiv($generation->duration, 60), $generation->duration % 60),
                'background' => config("audio.backgrounds.{$generation->background}.name"),
            ];
        }

        return view('pages.generation', ['generation' => $generation, 'track' => $track]);
    }

    public function status(Generation $generation): JsonResponse
    {
        return response()->json(['status' => $generation->status]);
    }

    public function download(Generation $generation): StreamedResponse|RedirectResponse
    {
        abort_unless($generation->status === Generation::DONE, 404);

        return TrackDownload::response($generation->file, 'moj-sabliminal.mp3');
    }

    /**
     * Клик по кнопке-замеру "Без ограничений". Оплаты нет: только фиксируем интерес.
     */
    public function paywall(Generation $generation): Response
    {
        if ($generation->paywall_clicked_at === null) {
            $generation->update(['paywall_clicked_at' => now()]);
        }

        return response()->noContent();
    }

    public function lead(Request $request): Response
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'consent' => ['accepted'],
            'token' => ['nullable', 'string', 'size:40'],
        ], [
            'email.*' => 'Укажите почту.',
            'consent.accepted' => 'Нужно согласие на обработку персональных данных.',
        ]);

        Lead::firstOrCreate(
            ['email' => mb_strtolower(trim($data['email'])), 'source' => 'paywall'],
            [
                'generation_id' => Generation::where('token', $data['token'] ?? '')->value('id'),
                'consent_at' => now(),
                'ip' => $request->ip(),
            ],
        );

        return response()->noContent();
    }

    /**
     * Один бесплатный трек в сутки на почту и ограничение по IP. Неудачные генерации не считаются.
     */
    private function enforceLimits(string $email, ?string $ip): void
    {
        $recent = fn () => Generation::where('status', '!=', Generation::FAILED)->where('created_at', '>', now()->subDay());

        if ($recent()->where('email', $email)->count() >= config('generator.per_email_per_day')) {
            throw ValidationException::withMessages([
                'email' => 'На эту почту сегодня уже сделан бесплатный трек. Следующий можно создать через сутки.',
            ]);
        }

        if ($ip && $recent()->where('ip', $ip)->count() >= config('generator.per_ip_per_day')) {
            throw ValidationException::withMessages([
                'form' => 'С вашего адреса сегодня создано слишком много треков. Попробуйте завтра.',
            ]);
        }
    }
}
