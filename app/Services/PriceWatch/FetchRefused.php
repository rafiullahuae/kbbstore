<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

/** SafeFetcher said no before (or instead of) reaching the network. The message is a constant phrase, safe to store. */
final class FetchRefused extends \RuntimeException
{
}
