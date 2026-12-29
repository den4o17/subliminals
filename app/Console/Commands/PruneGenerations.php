<?php

namespace App\Console\Commands;

use App\Models\Generation;
use App\Models\Lead;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneGenerations extends Command
{
    protected $signature = 'generations:prune';

    protected $description = 'Удаляет треки из генератора и записи о них, а также старые почты из формы подписки';

    public function handle(): int
    {
        $disk = Storage::disk(config('audio.disk'));
        $count = 0;

        Generation::where('created_at', '<', now()->subDays(config('generator.keep_days')))
            ->eachById(function (Generation $generation) use ($disk, &$count) {
                if ($generation->file) {
                    $disk->delete($generation->file);
                }
                $generation->delete();
                $count++;
            });

        $leads = Lead::where('created_at', '<', now()->subDays(config('generator.lead_keep_days')))->delete();

        $this->info("Удалено генераций: {$count}");
        $this->info("Удалено лидов: {$leads}");

        return self::SUCCESS;
    }
}
