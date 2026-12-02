// Цели Яндекс Метрики. Номер счетчика приходит из <meta name="metrika-id">;
// пока счетчик не подключен, цель пишется в консоль, чтобы ее было видно при разработке.
const counterId = document.querySelector('meta[name="metrika-id"]')?.content;

export function goal(name, params = {}) {
    if (counterId && typeof window.ym === 'function') {
        window.ym(Number(counterId), 'reachGoal', name, params);
    } else {
        console.debug('[goal]', name, params);
    }
}
