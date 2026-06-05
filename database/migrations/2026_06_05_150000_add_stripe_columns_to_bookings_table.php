<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'stripe_customer_id')) {
                $table->string('stripe_customer_id', 255)->nullable();
            }
            if (! Schema::hasColumn('bookings', 'stripe_payment_method_id')) {
                $table->string('stripe_payment_method_id', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $drops = [];
            if (Schema::hasColumn('bookings', 'stripe_payment_method_id')) {
                $drops[] = 'stripe_payment_method_id';
            }
            if (Schema::hasColumn('bookings', 'stripe_customer_id')) {
                $drops[] = 'stripe_customer_id';
            }
            if ($drops !== []) {
                $table->dropColumn($drops);
            }
        });
    }
};
