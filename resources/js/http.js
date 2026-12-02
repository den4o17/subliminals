// POST JSON на свой сервер с CSRF-токеном. Возвращает { ok, status, data }.
export async function postJson(url, body = {}) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify(body),
    });

    let data = null;
    try {
        data = await response.json();
    } catch {
        // Пустой ответ (204) или не JSON.
    }

    return { ok: response.ok, status: response.status, data };
}

// Первая ошибка по каждому полю из ответа Laravel 422: { field: 'текст' }.
export function fieldErrors(data) {
    const errors = {};
    for (const [key, messages] of Object.entries(data?.errors ?? {})) {
        // affirmations.3 -> affirmations
        const field = key.split('.')[0];
        errors[field] ??= messages[0];
    }
    return errors;
}
