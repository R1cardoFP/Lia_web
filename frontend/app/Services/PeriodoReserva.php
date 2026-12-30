<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Datas escolhidas no carrinho, prontas a mostrar nas páginas do catálogo.
 */
class PeriodoReserva
{
    private const DIAS_SEMANA = [
        2 => 'aos domingos',
        3 => 'às segundas-feiras',
        4 => 'às terças-feiras',
        5 => 'às quartas-feiras',
        6 => 'às quintas-feiras',
        7 => 'às sextas-feiras',
        8 => 'aos sábados',
    ];

    /**
     * Devolve null se ainda não houver datas guardadas.
     */
    public static function atual()
    {
        $reserve = session('reserve');
        $startDate = data_get($reserve, 'start_date');
        $endDate = data_get($reserve, 'end_date');
        if (!$startDate || !$endDate) {
            return null;
        }

        return self::de($startDate, $endDate, data_get($reserve, 'ciclica_id'));
    }

    /**
     * Período de uma reserva qualquer, com os dias que contam para o total.
     */
    public static function de($startDate, $endDate, $ciclicaId)
    {
        $inicio = Carbon::parse($startDate)->startOfDay();
        $fim = Carbon::parse($endDate)->startOfDay();
        $ciclicaId = (int) ($ciclicaId ?: 1);

        // Mesma conta do carrinho: numa reserva cíclica só contam os dias da semana escolhidos
        $dias = [];
        for ($data = $inicio->copy(); $data <= $fim; $data->addDay()) {
            if ($ciclicaId === 1 || $data->dayOfWeek === ($ciclicaId - 2)) {
                $dias[] = $data->format('Y-m-d');
            }
        }

        $texto = count($dias) . (count($dias) === 1 ? ' dia' : ' dias');

        return (object) [
            'inicio' => $inicio,
            'fim' => $fim,
            'dias' => $dias,
            'texto' => isset(self::DIAS_SEMANA[$ciclicaId])
                ? $texto . ', ' . self::DIAS_SEMANA[$ciclicaId]
                : $texto,
            'repeticao' => self::DIAS_SEMANA[$ciclicaId] ?? 'desligada',
        ];
    }
}
