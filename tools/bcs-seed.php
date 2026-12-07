<?php
require __DIR__.'/mbb-seed.php';
app(\App\Services\HeaderSettings::class)->save(['bc_mobile'=>true,'bc_desktop'=>true,'bc_above_mobile'=>5,'bc_below_mobile'=>0,'bc_above'=>5,'bc_below'=>0]);
\Illuminate\Support\Facades\Cache::flush();
echo "crumbs on\n";
