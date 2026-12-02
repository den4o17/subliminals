// Считает реально прослушанное время по событиям timeupdate.
// Перемотка не засчитывается: шаг между двумя событиями при обычном
// воспроизведении меньше секунды, все остальное - прыжок по треку.
const MAX_STEP = 1.5;

export function createListenTracker(thresholdSeconds, onReached) {
    let listened = 0;
    let last = null;
    let fired = false;

    return {
        // Вызывать при каждом timeupdate с текущей позицией трека.
        tick(position) {
            if (last !== null) {
                const step = position - last;
                if (step > 0 && step <= MAX_STEP) {
                    listened += step;
                }
            }
            last = position;

            if (!fired && listened >= thresholdSeconds) {
                fired = true;
                onReached();
            }
        },
        // Вызывать при паузе и смене трека: следующая позиция не связана с предыдущей.
        reset() {
            last = null;
        },
        get listened() {
            return listened;
        },
    };
}
