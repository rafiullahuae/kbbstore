<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PriceWatch\CheckRunner;
use Illuminate\Console\Command;

/**
 * Prices Updates' minute (routes/console.php): marks a stalled check failed, starts the scheduled check when it
 * is due (Prices Updates -> Settings: on by default, Monday and Thursday 07:30 UAE time), and runs whatever check
 * is waiting -- one at a time, under CheckRunner's run lock. With nothing due it is three indexed reads.
 */
class PricesRun extends Command
{
    protected $signature = 'kbb:prices-run';

    protected $description = 'Prices Updates: start the scheduled supplier price check when due, and run a waiting check.';

    public function handle(): int
    {
        CheckRunner::tick();

        return self::SUCCESS;
    }
}
