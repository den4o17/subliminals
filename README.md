# Саблиминалы: тест спроса

Сайт с бесплатными саблиминалами и генератором своих треков. Задача - за два месяца понять,
идет ли поисковый трафик и хотят ли люди делать свои треки. Без оплаты и личных кабинетов.

Стек: Laravel 13, PHP 8.5, MySQL, Blade, Tailwind 4, Vue 3 (плеер и форма генератора), ffmpeg.

## Локально

Сайт отдается Herd: http://subliminal.test. В терминале `php` по умолчанию может быть старой версии,
поэтому artisan запускается через `php85`.

```bash
php85 artisan migrate
npm install && npm run build     # или npm run dev
php85 artisan storage:link       # ссылка public/storage для локальных треков
php85 artisan test               # PHP-тесты (тесты звука требуют ffmpeg)
npm test                         # JS-тесты
```

## Контент

- Тема = файл `content/topics/{slug}.php`, имя файла становится адресом страницы.
  Поля: `order`, `name`, `h1`, `title`, `description`, `lead`, `affirmations`, `tracks`, `body` (Markdown), `related`.
- `tracks` в файле темы - что собирать: `['title' => ..., 'background' => ключ фона, 'minutes' => ...]`.
- `content/tracks.json` - манифест собранных треков. Его пишет команда сборки, руками не править.
  Страница показывает только треки из манифеста.
- Правила текстов: аффирмации от первого лица, в настоящем времени, без указания пола.
  Не берем здоровье и лечение, изменение тела, воздействие на другого человека, похудение.

## Треки

```bash
php85 artisan tracks:build                      # все темы, только изменившиеся
php85 artisan tracks:build sabliminal-na-dengi  # одна тема
php85 artisan tracks:build --force              # пересобрать все
php85 artisan tracks:build тема --voice-db=-6   # громкий голос, чтобы вычитать озвучку
```

Настройки звука - `config/audio.php`: громкость голоса, пауза, битрейт, список фонов.
Синтез речи выбирается через `TTS_DRIVER`: `say` (голос macOS, только разработка), `tone` (сигнал, для тестов),
`yandex` (Yandex SpeechKit, боевой). SpeechKit берет ключи из `YANDEX_API_KEY` и `YANDEX_FOLDER_ID`,
голос и скорость задаются через `TTS_YANDEX_VOICE` и `TTS_YANDEX_SPEED`. У ключа должна быть роль
`ai.speechkit-tts.user` (или область `yc.ai.speechkitTts.execute`); иначе заведите отдельный ключ
в `TTS_YANDEX_API_KEY`. Другой провайдер добавляется как еще один класс с интерфейсом
`App\Audio\Contracts\TtsProvider`.

Треки лежат на диске `AUDIO_DISK`: `public` локально, `s3` на бою. Чтобы выложить треки,
соберите их локально с боевыми ключами хранилища (`AUDIO_DISK=s3 php85 artisan tracks:build --force`)
и закоммитьте обновленный `content/tracks.json`.

## Генератор

Страница `/generator`: свои аффирмации (до 20) или цель одной фразой, фон из трех, почта.
Трек собирается в очереди и открывается по ссылке `/t/{токен}`, ссылка уходит письмом.

- Очередь: нужен постоянно работающий воркер `php85 artisan queue:work --tries=1 --timeout=600`. Значение `DB_QUEUE_RETRY_AFTER` (по умолчанию 660) должно оставаться больше таймаута задачи, иначе воркер может взять ее повторно.
- Расписание: `php85 artisan schedule:run` каждую минуту из cron; раз в сутки удаляет треки и данные генераций старше 30 дней, а почту из формы подписки — старше года.
- Режим "цель одной фразой" работает через YandexGPT и включается ключами `YANDEX_API_KEY` и `YANDEX_FOLDER_ID`.
  Без ключей остается только ввод своих фраз.
- Лимиты, длительность, цена на кнопке-замере и стоп-слова - `config/generator.php`.
- Запрещенные темы (здоровье, изменение тела, похудение, воздействие на другого человека, вред) проверяются
  по стоп-словам на входе и на ответе модели.
- Кнопка "Без ограничений" оплату не принимает: фиксирует клик в `generations.paywall_clicked_at`
  и собирает почту в таблицу `leads`.

## Аналитика

- `METRIKA_ID` - номер счетчика Яндекс Метрики. Пусто - счетчика нет, цели пишутся в консоль браузера.
- `YANDEX_VERIFICATION` - код подтверждения сайта в Яндекс Вебмастере.
- Цели нужно завести в Метрике вручную, тип "JavaScript-событие", с идентификаторами:
  `track_play`, `track_listen_3min`, `track_download`, `generation_start`, `generation_done`,
  `paywall_click`, `lead_submit`.

## Выкладка

Нужно на сервере: PHP 8.5 с FPM, MySQL, nginx, Composer, ffmpeg и ffprobe, supervisor или systemd для очереди.
Node нужен только для сборки фронтенда: `public/build` можно собрать локально и выложить вместе с кодом, тогда Node на сервере не нужен (шаг с `npm` в списке ниже можно пропустить).

`.env` на бою:

```
APP_ENV=production        # без этого robots.txt закрывает сайт от индексации
APP_DEBUG=false
APP_URL=https://домен
AUDIO_DISK=s3
AWS_ACCESS_KEY_ID=...  AWS_SECRET_ACCESS_KEY=...  AWS_BUCKET=...
AWS_DEFAULT_REGION=...  AWS_ENDPOINT=...  AWS_URL=...   # публичный адрес бакета
METRIKA_ID=...
YANDEX_VERIFICATION=...
YANDEX_API_KEY=...  YANDEX_FOLDER_ID=...                # YandexGPT и SpeechKit
MAIL_MAILER=smtp  MAIL_HOST=...  MAIL_FROM_ADDRESS=...    # письмо со ссылкой на трек
TTS_DRIVER=yandex         # боевой синтез речи: драйвера say на сервере нет
TTS_YANDEX_VOICE=alena    # голос SpeechKit, скорость - TTS_YANDEX_SPEED (по умолчанию 0.9)
```

Шаги при каждой выкладке:

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

Корень сайта в nginx - папка `public`. Файлы в бакете с треками должны быть доступны на чтение всем.
После первой выкладки: добавить сайт в Яндекс Вебмастер и отправить `https://домен/sitemap.xml`.
