@extends('layouts.app')

@section('title', 'Саблиминалы слушать онлайн бесплатно')
@section('description', 'Бесплатные саблиминалы на русском: слушайте онлайн или скачайте MP3. У каждого трека открыт полный список аффирмаций.')

@push('head')
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => config('app.name'), 'url' => route('home'), 'inLanguage' => 'ru'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl">Саблиминалы слушать онлайн</h1>
    <p class="mt-4 max-w-2xl text-lg">Бесплатные треки на русском. Включайте в браузере или скачивайте MP3. У каждого трека виден полный список аффирмаций, которые в нем звучат.</p>

    @if ($featured)
        <section class="mt-6 max-w-3xl rounded-xl border border-slate-200 bg-white p-5" aria-label="Популярные треки">
            @include('partials.player', ['tracks' => $featured, 'topic' => 'home'])
        </section>
    @endif

    <h2 id="topics" class="mt-10 text-xl font-semibold text-slate-900">Темы</h2>
    <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($topics as $topic)
            <li>
                <a href="{{ $topic->url() }}" class="block h-full rounded-xl border border-slate-200 bg-white p-5 hover:border-accent">
                    <span class="font-semibold text-slate-900">{{ $topic->name }}</span>
                    <span class="mt-1 block text-sm">{{ $topic->lead }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    @if ($articles->isNotEmpty())
        <h2 class="mt-10 text-xl font-semibold text-slate-900">Полезное</h2>
        <ul class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($articles as $article)
                <li>
                    <a href="{{ $article->url() }}" class="block h-full rounded-xl border border-slate-200 bg-white p-5 hover:border-accent">
                        <span class="font-semibold text-slate-900">{{ $article->name }}</span>
                        <span class="mt-1 block text-sm">{{ $article->lead }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="prose-content mt-12 max-w-3xl">
        <h2>Что такое саблиминал</h2>
        <p>Саблиминал - это аудиозапись, в которой короткие утверждения о себе, аффирмации, звучат тише фоновой музыки или шума. Слова почти не различить, поэтому трек можно слушать фоном: во время отдыха, прогулки или перед сном.</p>
        <p>Идея в том, чтобы регулярно возвращать внимание к своей цели. Научных доказательств того, что скрытые фразы меняют поведение, нет. Поэтому мы не обещаем результат и предлагаем относиться к саблиминалам как к спокойной ежедневной привычке, которая помогает настроиться.</p>

        <h2>Как слушать саблиминалы</h2>
        <ul>
            <li>Выберите одну тему и слушайте ее раз в день по 10-20 минут.</li>
            <li>Наденьте наушники и поставьте небольшую громкость: фон должен быть приятным, вслушиваться в слова не нужно.</li>
            <li>Слушайте курсом три-четыре недели, а потом оцените, что изменилось.</li>
            <li>Не включайте треки за рулем и во время дел, которые требуют внимания.</li>
        </ul>

        <h2>Чем эти треки отличаются от видео</h2>
        <p>В большинстве роликов с саблиминалами не видно, что именно записано под музыкой. Здесь у каждого трека опубликован полный текст: вы заранее знаете каждую фразу, которую слушаете. Все треки можно включить онлайн без регистрации или скачать в MP3 и слушать без интернета.</p>
        <p>Мы не делаем треки с обещаниями вылечить болезнь, изменить тело или повлиять на другого человека. Такие обещания - неправда, а в вопросах здоровья еще и опасны.</p>

        <h2>Свой саблиминал</h2>
        <p>Если готовые тексты вам не подходят, соберите трек из собственных аффирмаций в <a href="{{ route('generator') }}">генераторе</a>: напишите фразы, выберите фон и получите запись на почту.</p>
    </div>
@endsection
