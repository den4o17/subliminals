<?php

namespace App\Generator\Contracts;

use App\Generator\GoalRefused;

interface AffirmationWriter
{
    /**
     * Превращает цель одной фразой в список аффирмаций.
     *
     * @return list<string>
     *
     * @throws GoalRefused если на такую цель трек делать нельзя
     * @throws \RuntimeException если модель недоступна или ответила мусором
     */
    public function write(string $goal): array;
}
