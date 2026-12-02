<?php

namespace App\Jobs;

use App\Audio\TrackBuilder;
use App\Generator\Contracts\AffirmationWriter;
use App\Generator\GoalRefused;
use App\Generator\TextFilter;
use App\Mail\TrackReady;
use App\Models\Generation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class GenerateTrack implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    private const GENERIC_ERROR = 'Не получилось собрать трек. Попробуйте еще раз чуть позже: эта попытка в дневной лимит не засчитана.';

    public function __construct(public Generation $generation) {}

    public function handle(TrackBuilder $builder, AffirmationWriter $writer, TextFilter $filter): void
    {
        $generation = $this->generation;
        $generation->update(['status' => Generation::PROCESSING]);

        try {
            if ($generation->mode === 'goal') {
                $affirmations = $writer->write($generation->goal);

                // Модель могла написать что-то из запрещенных тем, хотя сама цель фильтр прошла.
                if ($blocked = $filter->check(...$affirmations)) {
                    throw new GoalRefused($filter->message($blocked));
                }

                $generation->update(['affirmations' => $affirmations]);
            }

            $file = "generated/{$generation->token}.mp3";
            $duration = $builder->build($generation->affirmations, $generation->background, config('generator.minutes') * 60, $file);

            $generation->update(['status' => Generation::DONE, 'file' => $file, 'duration' => $duration]);
        } catch (GoalRefused $e) {
            $generation->update(['status' => Generation::FAILED, 'error' => $e->getMessage()]);

            return;
        } catch (Throwable $e) {
            Log::error('Генерация трека не удалась', ['generation' => $generation->id, 'error' => $e->getMessage()]);
            $generation->update(['status' => Generation::FAILED, 'error' => self::GENERIC_ERROR]);

            return;
        }

        // Трек уже готов и виден на странице: сбой почты не должен превращать генерацию в неудачную.
        try {
            Mail::to($generation->email)->send(new TrackReady($generation));
        } catch (Throwable $e) {
            Log::error('Письмо о готовом треке не ушло', ['generation' => $generation->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Сюда попадаем, если задачу убил таймаут или воркер: иначе статус навсегда остался бы "собирается".
     */
    public function failed(?Throwable $e): void
    {
        $this->generation->update(['status' => Generation::FAILED, 'error' => self::GENERIC_ERROR]);
    }
}
