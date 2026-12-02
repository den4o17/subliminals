<script setup>
import { computed, reactive, ref } from 'vue';
import { fieldErrors, postJson } from '../http.js';
import { goal } from '../metrika.js';

const props = defineProps({
    // { storeUrl, privacyUrl, consentUrl, goalEnabled, maxAffirmations, maxGoalLength, minutes, backgrounds: [{ key, name }] }
    config: { type: Object, required: true },
});

const form = reactive({
    mode: 'affirmations',
    text: '',
    goal: '',
    background: props.config.backgrounds[0].key,
    email: '',
    consent: false,
});

const errors = ref({});
const sending = ref(false);

const lines = computed(() => form.text.split('\n').map((l) => l.trim()).filter(Boolean));
const tooMany = computed(() => lines.value.length > props.config.maxAffirmations);

async function submit() {
    if (sending.value) return;
    sending.value = true;
    errors.value = {};

    try {
        const { ok, status, data } = await postJson(props.config.storeUrl, {
            mode: form.mode,
            goal: form.goal,
            affirmations: lines.value,
            background: form.background,
            email: form.email,
            consent: form.consent,
        });

        if (ok) {
            goal('generation_start', { mode: form.mode, background: form.background });
            window.location.href = data.url;
            return; // кнопка остается заблокированной до перехода
        }

        errors.value = status === 422
            ? fieldErrors(data)
            : { form: status === 429 ? 'Слишком много попыток. Подождите минуту и попробуйте снова.' : 'Не получилось отправить форму. Попробуйте еще раз.' };
    } catch {
        errors.value = { form: 'Нет связи с сервером. Проверьте интернет и попробуйте еще раз.' };
    }

    sending.value = false;
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit">
        <fieldset v-if="config.goalEnabled">
            <legend class="font-medium text-slate-900">Текст трека</legend>
            <div class="mt-2 flex flex-wrap gap-2">
                <label
                    v-for="option in [{ key: 'affirmations', name: 'Свои аффирмации' }, { key: 'goal', name: 'Цель одной фразой' }]"
                    :key="option.key"
                    class="cursor-pointer rounded-full border px-4 py-2 text-sm"
                    :class="form.mode === option.key ? 'border-accent bg-accent text-white' : 'border-slate-200 bg-white hover:border-accent'"
                >
                    <input v-model="form.mode" type="radio" name="mode" :value="option.key" class="sr-only" />
                    {{ option.name }}
                </label>
            </div>
        </fieldset>

        <div v-if="form.mode === 'affirmations'">
            <label for="gen-text" class="font-medium text-slate-900">Ваши аффирмации</label>
            <p class="mt-1 text-sm text-slate-500">Каждая с новой строки, от первого лица и в настоящем времени. Например: Я спокойно выступаю перед людьми.</p>
            <textarea
                id="gen-text"
                v-model="form.text"
                rows="8"
                class="mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 focus:border-accent focus:outline-none"
                :aria-invalid="!!errors.affirmations"
            ></textarea>
            <p class="mt-1 text-sm tabular-nums" :class="tooMany ? 'text-red-600' : 'text-slate-500'">
                {{ lines.length }} из {{ config.maxAffirmations }}
            </p>
            <p v-if="errors.affirmations" class="mt-1 text-sm text-red-600">{{ errors.affirmations }}</p>
        </div>

        <div v-else>
            <label for="gen-goal" class="font-medium text-slate-900">Ваша цель</label>
            <p class="mt-1 text-sm text-slate-500">Одной фразой, о себе и своих поступках. Например: хочу спокойно выступать на совещаниях. Аффирмации под цель мы напишем сами и покажем вам вместе с треком.</p>
            <input
                id="gen-goal"
                v-model="form.goal"
                type="text"
                :maxlength="config.maxGoalLength"
                class="mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 focus:border-accent focus:outline-none"
                :aria-invalid="!!errors.goal"
            />
            <p v-if="errors.goal" class="mt-1 text-sm text-red-600">{{ errors.goal }}</p>
        </div>

        <fieldset>
            <legend class="font-medium text-slate-900">Фон</legend>
            <div class="mt-2 flex flex-wrap gap-2">
                <label
                    v-for="bg in config.backgrounds"
                    :key="bg.key"
                    class="inline-block cursor-pointer rounded-full border px-4 py-2 text-sm first-letter:uppercase"
                    :class="form.background === bg.key ? 'border-accent bg-accent text-white' : 'border-slate-200 bg-white hover:border-accent'"
                >
                    <input v-model="form.background" type="radio" name="background" :value="bg.key" class="sr-only" />
                    {{ bg.name }}
                </label>
            </div>
            <p v-if="errors.background" class="mt-1 text-sm text-red-600">{{ errors.background }}</p>
        </fieldset>

        <div>
            <label for="gen-email" class="font-medium text-slate-900">Почта</label>
            <p class="mt-1 text-sm text-slate-500">Пришлем ссылку на готовый трек. Один бесплатный трек в сутки на одну почту.</p>
            <input
                id="gen-email"
                v-model="form.email"
                type="email"
                autocomplete="email"
                class="mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 focus:border-accent focus:outline-none sm:max-w-sm"
                :aria-invalid="!!errors.email"
            />
            <p v-if="errors.email" class="mt-1 text-sm text-red-600">{{ errors.email }}</p>
        </div>

        <div>
            <label class="flex items-start gap-3 text-sm">
                <input v-model="form.consent" type="checkbox" class="mt-0.5 h-4 w-4 accent-accent" />
                <span>Даю согласие на <a :href="config.consentUrl" target="_blank" class="text-accent underline">обработку персональных данных</a>: почта нужна, чтобы прислать трек. <a :href="config.privacyUrl" target="_blank" class="text-accent underline">Политика</a>.</span>
            </label>
            <p v-if="errors.consent" class="mt-1 text-sm text-red-600">{{ errors.consent }}</p>
        </div>

        <p v-if="errors.form" class="text-sm text-red-600" role="alert">{{ errors.form }}</p>

        <button
            type="submit"
            class="rounded-full bg-accent px-6 py-3 font-medium text-white hover:bg-accent-dark disabled:opacity-60"
            :disabled="sending"
        >
            {{ sending ? 'Отправляем...' : `Создать трек на ${config.minutes} минут` }}
        </button>
    </form>
</template>
