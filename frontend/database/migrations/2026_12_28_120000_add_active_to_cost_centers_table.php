<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddActiveToCostCentersTable extends Migration
{
    public function up()
    {
        Schema::table('cost_centers', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('total_debt');
        });
    }

    public function down()
    {
        Schema::table('cost_centers', function (Blueprint $table) {
            $table->dropColumn('active');
        });
    }
}
