<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCostCenterIdToSpaceReservesTable extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('space_reserves', 'cost_center_id')) {
            Schema::table('space_reserves', function (Blueprint $table) {
                $table->unsignedBigInteger('cost_center_id')->nullable()->after('user_id');
                $table->foreign('cost_center_id')->references('id')->on('cost_centers')->onDelete('set null');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('space_reserves', 'cost_center_id')) {
            Schema::table('space_reserves', function (Blueprint $table) {
                $table->dropForeign(['cost_center_id']);
                $table->dropColumn('cost_center_id');
            });
        }
    }
}
