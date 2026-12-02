@extends('layouts.app')

@section('title', $article->title)
@section('description', $article->description)

@section('content')
    <article class="mx-auto max-w-3xl">
        <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">{{ $article->h1 }}</h1>
        <p class="mt-4 text-lg">{{ $article->lead }}</p>

        @if ($article->downloads)
            <section class="mt-6 divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white" aria-label="Треки для скачивания">
                @foreach ($topics as $topic)
                    @continue(! $topic->tracks)
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-4">
                        <a href="{{ $topic->url() }}" class="font-medium text-slate-900 hover:text-accent">{{ $topic->name }}</a>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($topic->playableTracks() as $track)
                                <a href="{{ $track['download_url'] }}"
                                   data-goal="track_download" data-goal-topic="{{ $topic->slug }}" data-goal-track="{{ $track['number'] }}"
                                   class="rounded-full border border-slate-200 px-3 py-1.5 text-sm hover:border-accent">
                                    MP3, {{ $track['duration_label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <section class="prose-content mt-8">
            {!! $article->bodyHtml() !!}
        </section>

        <section class="mt-10 rounded-xl bg-accent p-6 text-white">
            <h2 class="text-xl font-semibold">Сделать свой саблиминал</h2>
            <p class="mt-2">Напишите свои аффирмации, выберите фон и получите трек на почту. Бесплатно.</p>
            <a href="{{ route('generator') }}" class="mt-4 inline-block rounded-full bg-white px-5 py-2 font-medium text-accent-dark hover:bg-slate-100">Создать трек</a>
        </section>

        @unless ($article->downloads)
            <section class="mt-10">
                <h2 class="text-xl font-semibold text-slate-900">Треки по темам</h2>
                <ul class="mt-4 flex flex-wrap gap-2">
                    @foreach ($topics as $topic)
                        <li><a href="{{ $topic->url() }}" class="inline-block rounded-full border border-slate-200 bg-white px-4 py-2 text-sm text-slate-900 hover:border-accent">{{ $topic->name }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endunless

        @if ($others->isNotEmpty())
            <section class="mt-10">
                <h2 class="text-xl font-semibold text-slate-900">Читайте также</h2>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($others as $item)
                        <li><a href="{{ $item->url() }}" class="block rounded-xl border border-slate-200 bg-white px-5 py-4 font-medium text-slate-900 hover:border-accent">{{ $item->name }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
