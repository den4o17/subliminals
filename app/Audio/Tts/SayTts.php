<?php

namespace App\Audio\Tts;

use App\Audio\Contracts\TtsProvider;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Системный синтез macOS. Только для разработки: на сервере его нет.
 */
final readonly class SayTts implements TtsProvider
{
    public function __construct(private string $voice) {}

    public function synthesize(string $text, string $wavPath): void
    {
        $result = Process::timeout(60)->run(['say', '-v', $this->voice, '-o', $wavPath, '--data-format=LEI16@22050', $text]);

        if ($result->failed() || ! is_file($wavPath)) {
            throw new RuntimeException('Синтез say не удался: '.trim($result->errorOutput()));
        }
    }
}
