{{--
    Плеер. $tracks - результат Topic::playableTracks(), $topic - slug для целей Метрики.
    Vue монтируется в контейнер и заменяет серверный <audio> внутри.
--}}
<div data-player data-topic="{{ $topic }}" data-tracks="{{ json_encode($tracks, JSON_UNESCAPED_UNICODE) }}">
    @foreach ($tracks as $track)
        <div class="{{ $loop->first ? '' : 'mt-5 border-t border-slate-100 pt-5' }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <span class="font-medium text-slate-900">{{ $track['title'] }}</span>
                <span class="text-sm text-slate-500">{{ $track['background'] }}, {{ $track['duration_label'] }}</span>
            </div>
            <audio controls preload="none" src="{{ $track['url'] }}" class="mt-3 w-full"></audio>
            <a href="{{ $track['download_url'] }}" class="mt-3 inline-block text-sm font-medium text-accent hover:underline">Скачать MP3</a>
        </div>
    @endforeach
</div>
