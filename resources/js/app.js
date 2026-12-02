import { createApp } from 'vue';
import GeneratorForm from './generator/GeneratorForm.vue';
import Paywall from './generator/Paywall.vue';
import { goal } from './metrika.js';
import Player from './player/Player.vue';

// Vue-островки. Внутри контейнера может лежать серверная разметка
// для поисковиков и браузеров без JS; при монтировании Vue ее заменяет.
function mount(selector, component, props) {
    const el = document.querySelector(selector);
    if (el) createApp(component, props(el)).mount(el);
}

mount('[data-player]', Player, (el) => ({ tracks: JSON.parse(el.dataset.tracks), topic: el.dataset.topic }));
mount('[data-generator]', GeneratorForm, (el) => ({ config: JSON.parse(el.dataset.config) }));
mount('[data-paywall]', Paywall, (el) => ({ config: JSON.parse(el.dataset.config) }));

// Цели для обычных ссылок вне Vue: <a data-goal="track_download" data-goal-topic="..." data-goal-track="1">.
document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-goal]');
    if (!el) return;

    const params = {};
    for (const [key, value] of Object.entries(el.dataset)) {
        if (key.startsWith('goal') && key !== 'goal') {
            params[key.slice(4).toLowerCase()] = /^\d+$/.test(value) ? Number(value) : value;
        }
    }
    goal(el.dataset.goal, params);
});

// Страница результата, пока трек собирается: опрашиваем статус и перезагружаемся, когда он сменился.
const poll = document.querySelector('[data-poll-url]');
if (poll) {
    const timer = setInterval(async () => {
        try {
            const { status } = await (await fetch(poll.dataset.pollUrl, { headers: { Accept: 'application/json' } })).json();
            if (status !== poll.dataset.pollStatus) {
                clearInterval(timer);
                window.location.reload();
            }
        } catch {
            // Сеть моргнула - попробуем на следующем тике.
        }
    }, 3000);
}

// Цель "генерация завершена" - один раз на трек, даже если страницу открывали несколько раз.
const done = document.querySelector('[data-generation-done]');
if (done) {
    const key = `generation-done:${done.dataset.generationDone}`;
    let seen = false;
    try {
        seen = localStorage.getItem(key) === '1';
        localStorage.setItem(key, '1');
    } catch {
        // Хранилище недоступно (приватный режим) - цель уйдет при каждом открытии, это допустимо.
    }
    if (!seen) goal('generation_done');
}

// Уведомление о cookie: показываем, пока человек не нажал "Понятно".
const cookieNotice = document.querySelector('[data-cookie-notice]');
if (cookieNotice) {
    let accepted = false;
    try {
        accepted = localStorage.getItem('cookie-notice') === '1';
    } catch {
        // Хранилище недоступно - покажем уведомление, закрыть его все равно можно.
    }
    if (!accepted) {
        cookieNotice.hidden = false;
        cookieNotice.querySelector('[data-cookie-accept]').addEventListener('click', () => {
            cookieNotice.hidden = true;
            try {
                localStorage.setItem('cookie-notice', '1');
            } catch {
                // Не запомнили - покажем снова на следующей странице.
            }
        });
    }
}
