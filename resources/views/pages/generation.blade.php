@extends('layouts.app')

{{-- В адресе страницы секретный токен: счетчик Метрики здесь не подключаем, чтобы он не попал в аналитику. --}}
@section('metrika-off', '1')

@section('title', 'Ваш саблиминал')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    <div class="mx-auto max-w-2xl">
        @if ($generation->isPending())
            <div data-poll-url="{{ route('generation.status', $generation) }}" data-poll-status="{{ $generation->status }}">
                <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">Собираем ваш трек</h1>
                <p class="mt-4 text-lg">Обычно это занимает около минуты. Страница обновится сама, а ссылка придет на почту {{ $generation->email }}.</p>
                <div class="mt-6 h-2 overflow-hidden rounded-full bg-slate-200" role="status" aria-label="Трек собирается">
                    <div class="h-full w-1/3 animate-pulse rounded-full bg-accent"></div>
                </div>
            </div>
        @elseif ($generation->status === \App\Models\Generation::DONE)
            <div data-generation-done="{{ $generation->token }}">
                <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">Ваш саблиминал готов</h1>
                <p class="mt-4 text-lg">Слушайте онлайн или скачайте MP3. Ссылку на эту страницу мы отправили на почту.</p>

                <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5" aria-label="Трек">
                    @include('partials.player', ['tracks' => [$track], 'topic' => 'generated'])
                </section>

                <section class="mt-10">
                    <h2 class="text-xl font-semibold text-slate-900">Аффирмации в треке</h2>
                    @if ($generation->mode === 'goal')
                        <p class="mt-2">Написаны под вашу цель: {{ $generation->goal }}</p>
                    @endif
                    <ol class="mt-4 list-inside list-decimal space-y-2">
                        @foreach ($generation->affirmations as $affirmation)
                            <li>{{ $affirmation }}</li>
                        @endforeach
                    </ol>
                </section>

                <section class="mt-10">
                    <h2 class="text-xl font-semibold text-slate-900">Нужно больше треков?</h2>
                    <p class="mt-2">Бесплатно можно сделать один трек в сутки.</p>
                    <div class="mt-4" data-paywall data-config="{{ json_encode([
                        'price' => config('generator.paywall_price'),
                        'paywallUrl' => route('generation.paywall', $generation),
                        'leadUrl' => route('lead.store'),
                        'token' => $generation->token,
                        'email' => $generation->email,
                        'privacyUrl' => route('privacy'),
                        'consentUrl' => route('consent'),
                    ]) }}"></div>
                </section>

                <p class="mt-10 text-sm text-slate-500">Трек хранится {{ config('generator.keep_days') }} дней. Слушайте его раз в день по 10-20 минут на небольшой громкости.</p>
            </div>
        @else
            <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">Трек не получился</h1>
            <p class="mt-4 text-lg">{{ $generation->error }}</p>
            <a href="{{ route('generator') }}" class="mt-6 inline-block rounded-full bg-accent px-5 py-2 font-medium text-white hover:bg-accent-dark">Попробовать еще раз</a>
        @endif
    </div>
@endsection
