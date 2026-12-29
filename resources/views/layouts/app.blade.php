@inject('articleRepository', 'App\Content\ArticleRepository')
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <meta name="description" content="@yield('description')">
    <link rel="icon" href="/favicon.ico">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:description" content="@yield('description')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="ru_RU">
    @if (config('services.yandex_verification'))
        <meta name="yandex-verification" content="{{ config('services.yandex_verification') }}">
    @endif
    @if (config('services.metrika.id') && ! View::hasSection('metrika-off'))
        <meta name="metrika-id" content="{{ config('services.metrika.id') }}">
        <script>
            (function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};m[i].l=1*new Date();for(var j=0;j<document.scripts.length;j++){if(document.scripts[j].src===r){return;}}k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})(window,document,"script","https://mc.yandex.ru/metrika/tag.js","ym");
            ym({{ (int) config('services.metrika.id') }}, "init", {clickmap: true, trackLinks: true, accurateTrackBounce: true});
        </script>
    @endif
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-700 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-4">
            <a href="{{ route('home') }}" class="text-lg font-semibold text-slate-900">{{ config('app.name') }}</a>
            <nav class="flex items-center gap-5 text-sm">
                <a href="{{ route('home') }}#topics" class="hover:text-accent">Темы</a>
                @if ($howTo = $articleRepository->find('kak-slushat-sabliminaly'))
                    <a href="{{ $howTo->url() }}" class="hidden hover:text-accent sm:inline">Как слушать</a>
                @endif
                <a href="{{ route('generator') }}" class="rounded-full bg-accent px-4 py-2 font-medium text-white hover:bg-accent-dark">Создать свой</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8 sm:py-12">
        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto max-w-5xl space-y-2 px-4 py-6 text-sm text-slate-500">
            @if ($articleRepository->all()->isNotEmpty())
                <nav class="flex flex-wrap gap-x-5 gap-y-1 pb-2" aria-label="Справка">
                    @foreach ($articleRepository->all() as $item)
                        <a href="{{ $item->url() }}" class="text-slate-700 hover:text-accent">{{ $item->name }}</a>
                    @endforeach
                </nav>
            @endif
            <p>Это не медицинская услуга. Саблиминалы не заменяют помощь врача или психолога, результат не гарантируется.</p>
            <p>
                &copy; {{ date('Y') }} {{ config('app.name') }}
                · <a href="{{ route('privacy') }}" class="hover:text-accent">Политика обработки персональных данных</a>
                · <a href="{{ route('consent') }}" class="hover:text-accent">Согласие на обработку</a>
            </p>
        </div>
    </footer>

    {{-- Уведомление о cookie. Скрыто, пока JS не убедится, что человек его еще не закрывал. --}}
    <div data-cookie-notice hidden class="fixed inset-x-0 bottom-0 z-10 border-t border-slate-200 bg-white px-4 py-3 shadow-lg">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 text-sm">
            <p>Сайт использует cookie и Яндекс Метрику, чтобы понимать, какие страницы нужны посетителям. <a href="{{ route('privacy') }}" class="text-accent underline">Подробнее</a></p>
            <button type="button" data-cookie-accept class="rounded-full bg-accent px-4 py-1.5 font-medium text-white hover:bg-accent-dark">Понятно</button>
        </div>
    </div>
    @if (config('services.metrika.id') && ! View::hasSection('metrika-off'))
        <noscript><div><img src="https://mc.yandex.ru/watch/{{ (int) config('services.metrika.id') }}" style="position:absolute; left:-9999px;" alt=""></div></noscript>
    @endif
    @stack('scripts')
</body>
</html>
