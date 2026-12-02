<script setup>
import { ref } from 'vue';
import { fieldErrors, postJson } from '../http.js';
import { goal } from '../metrika.js';

const props = defineProps({
    // { price, paywallUrl, leadUrl, privacyUrl, consentUrl, token, email }
    config: { type: Object, required: true },
});

const opened = ref(false);
const email = ref(props.config.email);
const consent = ref(false);
const errors = ref({});
const sending = ref(false);
const sent = ref(false);

function open() {
    if (opened.value) return;
    opened.value = true;
    goal('paywall_click');
    // Интерес фиксируем и на сервере: Метрику часть посетителей блокирует.
    postJson(props.config.paywallUrl).catch(() => {});
}

async function submit() {
    if (sending.value) return;
    sending.value = true;
    errors.value = {};

    try {
        const { ok, status, data } = await postJson(props.config.leadUrl, {
            email: email.value,
            consent: consent.value,
            token: props.config.token,
        });

        if (ok) {
            sent.value = true;
            goal('lead_submit');
        } else {
            errors.value = status === 422 ? fieldErrors(data) : { form: 'Не получилось сохранить почту. Попробуйте еще раз.' };
        }
    } catch {
        errors.value = { form: 'Нет связи с сервером. Попробуйте еще раз.' };
    }

    sending.value = false;
}
</script>

<template>
    <div>
        <button
            type="button"
            class="rounded-full bg-accent px-6 py-3 font-medium text-white hover:bg-accent-dark"
            :aria-expanded="opened"
            @click="open"
        >
            Без ограничений - {{ config.price }} ₽ в месяц
        </button>

        <div v-if="opened" class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-5">
            <template v-if="!sent">
                <p class="font-medium text-slate-900">Подписки пока нет</p>
                <p class="mt-1 text-sm">Мы только проверяем, нужна ли она. Денег сейчас не берем. Оставьте почту, и мы напишем, когда подписка появится.</p>

                <form class="mt-4 space-y-3" novalidate @submit.prevent="submit">
                    <div>
                        <label for="lead-email" class="sr-only">Почта</label>
                        <input
                            id="lead-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            class="w-full rounded-xl border border-slate-300 bg-white p-3 focus:border-accent focus:outline-none sm:max-w-sm"
                        />
                        <p v-if="errors.email" class="mt-1 text-sm text-red-600">{{ errors.email }}</p>
                    </div>
                    <div>
                        <label class="flex items-start gap-3 text-sm">
                            <input v-model="consent" type="checkbox" class="mt-0.5 h-4 w-4 accent-accent" />
                            <span>Даю согласие на <a :href="config.consentUrl" target="_blank" class="text-accent underline">обработку персональных данных</a>: почта нужна, чтобы сообщить о запуске подписки. <a :href="config.privacyUrl" target="_blank" class="text-accent underline">Политика</a>.</span>
                        </label>
                        <p v-if="errors.consent" class="mt-1 text-sm text-red-600">{{ errors.consent }}</p>
                    </div>
                    <p v-if="errors.form" class="text-sm text-red-600" role="alert">{{ errors.form }}</p>
                    <button type="submit" class="rounded-full border border-accent px-5 py-2 font-medium text-accent hover:bg-accent hover:text-white disabled:opacity-60" :disabled="sending">
                        Сообщить мне
                    </button>
                </form>
            </template>
            <p v-else class="font-medium text-slate-900">Спасибо. Напишем, когда подписка появится.</p>
        </div>
    </div>
</template>
