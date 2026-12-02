<?php

namespace App\Audio;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TrackDownload
{
    /**
     * Отдает трек как вложение с понятным именем файла.
     * С S3 файл не гоним через PHP: редирект на временную ссылку хранилища.
     */
    public static function response(string $file, string $name): StreamedResponse|RedirectResponse
    {
        $diskName = config('audio.disk');
        $disk = Storage::disk($diskName);

        if (config("filesystems.disks.{$diskName}.driver") === 's3') {
            return redirect()->away($disk->temporaryUrl($file, now()->addMinutes(10), [
                'ResponseContentDisposition' => "attachment; filename={$name}",
                'ResponseContentType' => 'audio/mpeg',
            ]));
        }

        abort_unless($disk->exists($file), 404);

        return $disk->download($file, $name, ['Content-Type' => 'audio/mpeg']);
    }
}
