@extends('layouts.app')

@section('title', $topic->title)
@section('description', $topic->description)

@push('head')
    @foreach ($topic->structuredData() as $item)
        <script type="application/ld+json">{!! json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endforeach
@endpush

@section('content')
    <article class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">{{ $topic->h1 }}</h1>
        <p class="mt-4 text-lg">{{ $topic->lead }}</p>

        <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5" aria-label="Треки">
            @if ($tracks)
                @include('partials.player', ['tracks' => $tracks, 'topic' => $topic->slug])
            @else
                <p>Треки для этой темы готовятся и скоро появятся. Список аффирмаций уже можно посмотреть ниже.</p>
            @endif
        </section>
        @if ($howTo)
            <p class="mt-3 text-sm"><a href="{{ $howTo->url() }}" class="text-accent hover:underline">{{ $howTo->name }}</a></p>
        @endif

        <section class="mt-10">
            <h2 class="text-xl font-semibold text-slate-900">Аффирмации в треке</h2>
            <p class="mt-2">Это полный текст, который звучит под фоном. Ничего скрытого в треке нет.</p>
            <ol class="mt-4 grid list-inside list-decimal gap-x-8 gap-y-2 sm:grid-cols-2">
                @foreach ($topic->affirmations as $affirmation)
                    <li>{{ $affirmation }}</li>
                @endforeach
            </ol>
        </section>

        <section class="mt-10 rounded-xl bg-accent p-6 text-white">
            <h2 class="text-xl font-semibold">Сделать свой саблиминал</h2>
            <p class="mt-2">Напишите свои аффирмации, выберите фон и получите трек на почту. Бесплатно.</p>
            <a href="{{ route('generator') }}" class="mt-4 inline-block rounded-full bg-white px-5 py-2 font-medium text-accent-dark hover:bg-slate-100">Создать трек</a>
        </section>

        <section class="prose-content mt-10">
            {!! $topic->bodyHtml() !!}
        </section>

        @if ($related->isNotEmpty())
            <section class="mt-10">
                <h2 class="text-xl font-semibold text-slate-900">Другие темы</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($related as $item)
                        <li>
                            <a href="{{ $item->url() }}" class="block rounded-xl border border-slate-200 bg-white px-5 py-4 font-medium text-slate-900 hover:border-accent">{{ $item->name }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
