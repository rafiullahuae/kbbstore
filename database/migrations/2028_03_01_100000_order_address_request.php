<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (4 Dec 2026) "Ask to confirm address" on the order screen: when the email went, so the screen shows
 * "Address email sent · <date, time>" and a second send must say so (the "Ask for UAE number" rules,
 * App\Http\Controllers\Admin\OrderAddressRequestController).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'address_request_sent_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('address_request_sent_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'address_request_sent_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('address_request_sent_at');
            });
        }
    }
};
