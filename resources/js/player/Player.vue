<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { goal } from '../metrika.js';
import { createListenTracker } from './listenTracker.js';

const props = defineProps({
    // [{ number, title, url, download_url, duration, duration_label, background, topic? }]
    // topic у трека есть на главной, где в одном плеере собраны треки разных тем.
    tracks: { type: Array, required: true },
    topic: { type: String, required: true },
});

const LISTEN_GOAL_SECONDS = 180;

const audio = ref(null);
const index = ref(0);
const playing = ref(false);
const position = ref(0);
// До загрузки метаданных показываем длительность из файла темы.
const duration = ref(props.tracks[0].duration);
const failed = ref(false);

const current = computed(() => props.tracks[index.value]);
const goalTopic = () => current.value.topic ?? props.topic;

let started = false;
const tracker = createListenTracker(LISTEN_GOAL_SECONDS, () => goal('track_listen_3min', { topic: goalTopic() }));

function clock(seconds) {
    const s = Math.max(0, Math.floor(seconds));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

async function play() {
    failed.value = false;
    try {
        await audio.value.play();
    } catch {
        failed.value = true;
    }
}

function toggle() {
    playing.value ? audio.value.pause() : play();
}

function select(i) {
    if (i === index.value) return;
    const resume = playing.value;
    tracker.reset();
    index.value = i;
    position.value = 0;
    duration.value = props.tracks[i].duration;
    // src у <audio> меняется после перерисовки, поэтому запуск - из события canplay.
    if (resume) audio.value.addEventListener('canplay', play, { once: true });
}

function seek(event) {
    tracker.reset();
    audio.value.currentTime = Number(event.target.value);
    position.value = audio.value.currentTime;
}

function onPlay() {
    playing.value = true;
    if (!started) {
        started = true;
        goal('track_play', { topic: goalTopic(), track: current.value.number });
    }
}

function onPause() {
    playing.value = false;
    tracker.reset();
}

function onTime() {
    position.value = audio.value.currentTime;
    if (playing.value) tracker.tick(position.value);
}

function onMeta() {
    if (Number.isFinite(audio.value.duration)) duration.value = audio.value.duration;
}

function onDownload() {
    goal('track_download', { topic: goalTopic(), track: current.value.number });
}

onBeforeUnmount(() => audio.value?.pause());
</script>

<template>
    <div>
        <div v-if="tracks.length > 1" class="mb-5 flex flex-wrap gap-2" role="group" aria-label="Выбор трека">
            <button
                v-for="(track, i) in tracks"
                :key="track.url"
                type="button"
                class="rounded-full border px-4 py-2 text-left text-sm"
                :class="i === index ? 'border-accent bg-accent text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-accent'"
                :aria-pressed="i === index"
                @click="select(i)"
            >
                <span class="font-medium">{{ track.title }}</span>
                <span class="opacity-80"> · {{ track.background }}, {{ track.duration_label }}</span>
            </button>
        </div>

        <div class="flex items-center gap-4">
            <button
                type="button"
                class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-accent text-white hover:bg-accent-dark"
                :aria-label="playing ? 'Пауза' : 'Слушать'"
                @click="toggle"
            >
                <svg v-if="playing" viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true">
                    <path d="M6 5h4v14H6zM14 5h4v14h-4z" />
                </svg>
                <svg v-else viewBox="0 0 24 24" class="h-6 w-6 translate-x-0.5" fill="currentColor" aria-hidden="true">
                    <path d="M7 4.5v15l12-7.5z" />
                </svg>
            </button>

            <div class="min-w-0 flex-1">
                <div class="truncate font-medium text-slate-900">{{ current.title }} · {{ current.background }}</div>
                <input
                    type="range"
                    class="mt-2 w-full accent-accent"
                    min="0"
                    :max="duration"
                    step="1"
                    :value="position"
                    aria-label="Позиция в треке"
                    @input="seek"
                />
                <div class="flex justify-between text-xs text-slate-500 tabular-nums">
                    <span>{{ clock(position) }}</span>
                    <span>{{ clock(duration) }}</span>
                </div>
            </div>
        </div>

        <p v-if="failed" class="mt-3 text-sm text-red-600">Не получилось запустить трек. Обновите страницу или скачайте файл.</p>

        <a
            :href="current.download_url"
            class="mt-4 inline-block rounded-full border border-slate-200 px-4 py-2 text-sm font-medium text-slate-900 hover:border-accent"
            @click="onDownload"
        >Скачать MP3</a>

        <audio
            ref="audio"
            :src="current.url"
            preload="metadata"
            @play="onPlay"
            @pause="onPause"
            @ended="onPause"
            @timeupdate="onTime"
            @loadedmetadata="onMeta"
            @error="failed = true"
        ></audio>
    </div>
</template>
