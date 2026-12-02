<?php

return [

    // Диск, на котором лежат готовые MP3. Локально - public, на бою - s3.
    'disk' => env('AUDIO_DISK', 'public'),

    // Рабочая папка сборки: фразы и промежуточные файлы, удаляются после каждого трека.
    'tmp' => storage_path('app/private/audio-tmp'),

    'ffmpeg' => env('FFMPEG_BIN', 'ffmpeg'),
    'ffprobe' => env('FFPROBE_BIN', 'ffprobe'),

    /*
     * Синтез речи. say - системный голос macOS, только для разработки.
     * tone - короткий сигнал вместо фразы: для тестов и машин без синтеза.
     * yandex - Yandex SpeechKit, боевой провайдер; использует те же ключи, что YandexGPT.
     */
    'tts' => [
        'driver' => env('TTS_DRIVER', 'say'),
        'say' => ['voice' => env('TTS_SAY_VOICE', 'Milena')],
        'yandex' => [
            'api_key' => env('TTS_YANDEX_API_KEY', env('YANDEX_API_KEY', '')),
            'folder_id' => env('TTS_YANDEX_FOLDER_ID', env('YANDEX_FOLDER_ID', '')),
            'voice' => env('TTS_YANDEX_VOICE', 'alena'),
            'speed' => (float) env('TTS_YANDEX_SPEED', 0.9),
            'url' => env('TTS_YANDEX_URL', 'https://tts.api.cloud.yandex.net/speech/v1/tts:synthesize'),
        ],
    ],

    // Сведение. Громкости в дБ относительно исходника: голос должен быть тише фона.
    'voice_db' => (float) env('AUDIO_VOICE_DB', -26),
    'background_db' => (float) env('AUDIO_BACKGROUND_DB', 0),
    'pause_seconds' => 1.5,   // тишина после каждой аффирмации
    'fade_seconds' => 3,      // плавное начало и конец трека
    'bitrate' => '96k',
    'channels' => 2,

    /*
     * Фоны. lavfi - звук, который ffmpeg генерирует сам (лицензия не нужна),
     * file - путь к файлу с музыкой от корня проекта. Лицензии на музыку хранить рядом с файлами.
     */
    'backgrounds' => [
        'pink' => ['name' => 'розовый шум', 'lavfi' => 'anoisesrc=color=pink:amplitude=0.2:sample_rate=44100'],
        'brown' => ['name' => 'коричневый шум', 'lavfi' => 'anoisesrc=color=brown:amplitude=0.4:sample_rate=44100'],
        'white' => ['name' => 'мягкий белый шум', 'lavfi' => 'anoisesrc=color=white:amplitude=0.12:sample_rate=44100,lowpass=f=5000'],
    ],

];
