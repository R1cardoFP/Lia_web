<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddManutencaoToKitUnityStatesTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('kit_unity_states') && !DB::table('kit_unity_states')->where('id', 4)->exists()) {
            DB::table('kit_unity_states')->insert([
                'id' => 4,
                'description' => 'manutencao',
            ]);
        }
    }

    public function down()
    {
        if (Schema::hasTable('kit_unity_states')) {
            DB::table('kit_unity_states')->where('id', 4)->where('description', 'manutencao')->delete();
        }
    }
}
