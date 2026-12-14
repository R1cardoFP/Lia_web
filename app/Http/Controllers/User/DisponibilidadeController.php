<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Carbon\Carbon;

class DisponibilidadeController extends Controller
{
    public function index()
    {
        $now = Carbon::now();
        return $this->renderMonth((int) $now->month, (int) $now->year);
    }

    public function nextMonth($oldMonth, $oldYear)
    {
        $month = (int) $oldMonth + 1;
        $year = (int) $oldYear;
        if ($month === 13) {
            $month = 1;
            $year++;
        }

        return $this->renderMonth($month, $year);
    }

    public function previousMonth($oldMonth, $oldYear)
    {
        $month = (int) $oldMonth - 1;
        $year = (int) $oldYear;
        if ($month === 0) {
            $month = 12;
            $year--;
        }

        return $this->renderMonth($month, $year);
    }

    private function renderMonth($month, $year)
    {
        $response = app(NodeApiClient::class)->getAsUser('disponibilidade', [
            'month' => $month,
            'year' => $year,
        ]);
        $horarios = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];

        $dias = [];
        $descricoes = [];
        foreach ($horarios as $horario) {
            $dias[] = (int) date('d', strtotime($horario['data']));
            $descricoes[] = $horario['descricao'];
        }

        return view('user.disponibilidade.info', [
            'dias' => $dias,
            'descricoes' => $descricoes,
            'month' => $month,
            'year' => $year,
        ]);
    }
}
