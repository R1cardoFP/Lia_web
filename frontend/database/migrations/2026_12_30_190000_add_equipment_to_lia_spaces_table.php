<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipamento dos postos: pc, teclado e rato em lia_spaces e lia_code em space_items.
 * As migrações de 2022 já preveem estas colunas, mas há bases de dados criadas antes disso.
 */
class AddEquipmentToLiaSpacesTable extends Migration
{
    public function up()
    {
        foreach (['pc', 'teclado', 'rato'] as $coluna) {
            if (! Schema::hasColumn('lia_spaces', $coluna)) {
                Schema::table('lia_spaces', function (Blueprint $table) use ($coluna) {
                    $table->string($coluna)->nullable();
                });
            }
        }

        if (! Schema::hasColumn('space_items', 'lia_code')) {
            Schema::table('space_items', function (Blueprint $table) {
                $table->string('lia_code')->nullable();
            });
        }
    }

    public function down()
    {
        // As colunas ficam: podem ter dados e podem ter sido criadas pelas migrações de 2022
    }
}
