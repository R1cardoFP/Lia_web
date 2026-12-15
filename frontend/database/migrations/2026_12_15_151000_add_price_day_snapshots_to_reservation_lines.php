<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPriceDaySnapshotsToReservationLines extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('item_reserve', 'price_day')) {
            Schema::table('item_reserve', function (Blueprint $table) {
                $table->decimal('price_day', 8, 2)->nullable();
            });
        }

        if (!Schema::hasColumn('kit_reserve', 'price_day')) {
            Schema::table('kit_reserve', function (Blueprint $table) {
                $table->decimal('price_day', 8, 2)->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('item_reserve', 'price_day')) {
            Schema::table('item_reserve', function (Blueprint $table) {
                $table->dropColumn('price_day');
            });
        }

        if (Schema::hasColumn('kit_reserve', 'price_day')) {
            Schema::table('kit_reserve', function (Blueprint $table) {
                $table->dropColumn('price_day');
            });
        }
    }
}
