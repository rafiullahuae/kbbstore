<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (3 Dec 2026) "if user update their phone number, then that order must be slightly highlighted in the list ... and
 * the same feature for Address update too." phone_updated_at already exists (2027_11_15_100000_order_phone_request);
 * address_updated_at is when the customer corrected the delivery address on the order-received page
 * (Store\OrderAddressController). The admin and owner-app order lists highlight a row carrying either.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'address_updated_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('address_updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'address_updated_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('address_updated_at');
            });
        }
    }
};
