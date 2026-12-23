<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Quiqup: an order turns Shipped as soon as Quiqup has the parcel, whatever
 * state Quiqup reports first (the owner, 23 Dec 2026: "upon receiving the
 * orders by quiqup, the statuses are not changing to shipped of any order. and
 * once it delivered, then status changes directly to completed").
 *
 * Only "collected" was mapped to Shipped, and his parcels never report it: they
 * go from booked straight to the hub, in transit or out for delivery, so the
 * order sat in Processing until "Delivered" made it Completed.
 *
 * The code's defaults change in QuiqupStates; this writes the same change
 * into the SAVED Statuses tab (Store -> Quiqup -> Statuses), which overrides
 * the defaults once the owner has saved it. A state is changed only while it
 * still reads "no change" -- a status the owner picked himself is kept. The
 * states are written here, not read from QuiqupStates: a migration may not read
 * a class the same package changes (2.60.730).
 */
return new class extends Migration
{
    private const STATES = ['collected', 'received_at_depot', 'at_depot', 'in_transit', 'scheduled', 'out_for_delivery', 'delivery_failed'];

    public function up(): void
    {
        if (! Schema::hasTable('quiqup_config')) {
            return;
        }

        $row = DB::table('quiqup_config')->where('id', 'sandbox')->first(['options']);
        $options = $row === null ? null : json_decode((string) $row->options, true);

        if (! is_array($options) || ! is_array($options['statuses'] ?? null)) {
            return; // nothing saved: the new defaults apply as they are
        }

        $changed = false;

        foreach (self::STATES as $state) {
            if (is_array($options['statuses'][$state] ?? null) && (string) ($options['statuses'][$state]['status'] ?? '') === '') {
                $options['statuses'][$state]['status'] = 'shipped';
                $changed = true;
            }
        }

        if ($changed) {
            DB::table('quiqup_config')->where('id', 'sandbox')->update(['options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
