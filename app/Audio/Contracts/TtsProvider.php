<?php

namespace App\Audio\Contracts;

interface TtsProvider
{
    /**
     * Озвучивает одну фразу и пишет ее в WAV-файл по указанному пути.
     *
     * @throws \RuntimeException если синтез не удался
     */
    public function synthesize(string $text, string $wavPath): void;
}
