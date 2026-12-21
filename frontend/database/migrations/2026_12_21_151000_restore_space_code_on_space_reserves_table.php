<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RestoreSpaceCodeOnSpaceReservesTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('space_reserves') ||
            !Schema::hasTable('lia_space_space_reserve') ||
            !Schema::hasTable('lia_spaces')) {
            throw new \RuntimeException('Cannot restore space_code because the LIA reservation tables are missing.');
        }

        if (!Schema::hasColumn('space_reserves', 'space_code')) {
            Schema::table('space_reserves', function (Blueprint $table) {
                $table->integer('space_code')->nullable();
            });
        }

        DB::table('space_reserves as sr')
            ->join('lia_space_space_reserve as link', 'link.space_reserve_id', '=', 'sr.id')
            ->join('lia_spaces as space', 'space.id', '=', 'link.lia_space_id')
            ->whereNull('sr.space_code')
            ->update(['sr.space_code' => DB::raw('space.space_code')]);

        if (DB::table('space_reserves')->whereNull('space_code')->exists()) {
            throw new \RuntimeException(
                'Some LIA reservations have no linked space. Add their links to lia_space_space_reserve, then rerun this migration.'
            );
        }
    }

    public function down()
    {
    }
}
