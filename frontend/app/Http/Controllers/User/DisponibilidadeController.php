<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Carbon\Carbon;

class DisponibilidadeController extends Controller
{
    private const FUSO = 'Europe/Lisbon';
    private const SEMANA = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
    private const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function index()
    {
        $now = Carbon::now(self::FUSO);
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

        // Pode haver mais do que um horário no mesmo dia
        $descricoes = [];
        foreach ($horarios as $horario) {
            $descricoes[substr($horario['data'], 0, 10)][] = trim((string) $horario['descricao']) ?: 'Horas por indicar';
        }

        $hoje = Carbon::now(self::FUSO)->format('Y-m-d');
        $primeiro = Carbon::create($year, $month, 1);
        $dias = [];
        for ($data = $primeiro->copy(); $data->month === $primeiro->month; $data->addDay()) {
            $iso = $data->format('Y-m-d');
            $dias[] = (object) [
                'data' => $iso,
                'numero' => $data->day,
                'nome' => self::SEMANA[$data->dayOfWeek] . ', ' . $data->day . ' de ' . mb_strtolower(self::MESES[$month - 1]),
                'descricoes' => $descricoes[$iso] ?? [],
                'passou' => $iso < $hoje,
                'hoje' => $iso === $hoje,
            ];
        }

        // Dias a que ainda se pode ir. O primeiro (hoje, se tiver horário) aparece escolhido
        $proximos = array_values(array_filter($dias, function ($dia) {
            return $dia->descricoes && !$dia->passou;
        }));

        return view('user.disponibilidade.info', [
            'mes' => self::MESES[$month - 1] . ' ' . $year,
            'month' => $month,
            'year' => $year,
            'vazios' => $primeiro->dayOfWeekIso - 1, // a semana começa à segunda-feira
            'dias' => $dias,
            'proximos' => $proximos,
            'escolhido' => $proximos ? $proximos[0]->data : null,
            'mesPassou' => end($dias)->passou,
            'tinhaHorarios' => !empty($descricoes),
        ]);
    }
}
