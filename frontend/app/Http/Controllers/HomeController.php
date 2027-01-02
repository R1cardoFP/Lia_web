<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromView;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Services\NodeApiClient;
use App\Services\PdfDownloadService;
use RuntimeException;



class HomeController extends Controller
{
    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
 public function index()
    {
        $categories = app(NodeApiClient::class)->getCategories();
        session()->put('categories', $categories);
        return view('layouts.inicio');
    }

    public function catalogo()
    {
        $categories = app(NodeApiClient::class)->getCategories();
        session()->put('categories', $categories);
        return view('layouts.menu', ['categories' => $categories]);
    }

   public function adminIndex(Request $request)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            $validator = Validator::make($request->query(), [
                'start_date' => 'nullable|date_format:Y-m-d|required_with:end_date',
                'end_date' => 'nullable|date_format:Y-m-d|required_with:start_date',
            ]);
            $chartStartDate = is_string($request->query('start_date'))
                ? $request->query('start_date')
                : '';
            $chartEndDate = is_string($request->query('end_date'))
                ? $request->query('end_date')
                : '';

            if (!$validator->fails() && $chartStartDate !== '' && $chartEndDate !== '' &&
                $chartStartDate > $chartEndDate) {
                $validator->errors()->add('end_date', 'A data de fim não pode ser anterior à data de início.');
            }

            $chartDataAvailable = !$validator->fails();
            $chartFilters = $chartDataAvailable && $chartStartDate !== '' && $chartEndDate !== ''
                ? ['start_date' => $chartStartDate, 'end_date' => $chartEndDate]
                : [];
            $response = app(NodeApiClient::class)->getAsUser('admin/dashboard', $chartFilters);
            $data = $response['data'] ?? null;
            if (!is_array($data) || !isset($data['reserves']) || !is_array($data['reserves'])) {
                throw new RuntimeException('A API Node devolveu dados inválidos para o painel administrativo.');
            }

            $reserves = collect($data['reserves'])->map(function ($reserve) {
                $reserve = (object) $reserve;
                foreach (['user', 'reserveState', 'costCenter', 'ciclica'] as $relation) {
                    if (isset($reserve->{$relation}) && is_array($reserve->{$relation})) {
                        $reserve->{$relation} = (object) $reserve->{$relation};
                    }
                }

                return $reserve;
            });
            $ongoingReserves = $reserves->filter(fn($r) => isset($r->reserveState->id) && in_array((int) $r->reserveState->id, [7, 8], true));
            $ongoingCount = $ongoingReserves->count();
            $pendingCount = $reserves->filter(fn($r) => isset($r->reserveState->id) && (int) $r->reserveState->id === 1)->count();
            $delayedReserves = $reserves->filter(fn($r) => isset($r->reserveState->id) && (int) $r->reserveState->id === 4);
            $totalCost = (float) ($data['total_cost'] ?? 0);
            $totalDebt = (float) ($data['total_debt'] ?? 0);
            $totalUsers = (int) ($data['total_users'] ?? 0);
            $labels = $chartDataAvailable ? ($data['cost_centers'] ?? []) : [];
            $values = $chartDataAvailable ? ($data['cost_center_totals'] ?? []) : [];
            $popularItems = $chartDataAvailable ? ($data['popular_items'] ?? []) : [];
            $topNomes = collect($popularItems)->pluck('nome')->all();
            $topValores = collect($popularItems)->pluck('total')->all();
            $topDinheiro = collect($data['top_revenue'] ?? []);
            $errors = new \Illuminate\Support\ViewErrorBag;
            $errors->put('default', $validator->errors());

            return view('layouts.admin-home', compact(
                'reserves', 'ongoingReserves', 'ongoingCount', 'pendingCount', 'delayedReserves',
                'totalCost', 'totalDebt', 'totalUsers', 'labels', 'values', 'topNomes', 'topValores',
                'topDinheiro', 'chartStartDate', 'chartEndDate', 'errors'
            ));
        }
        return redirect('/');
    }

   public function PDFItensDisp()
    {
        $response = app(NodeApiClient::class)->getAsUser('admin/reports/units', ['state_id' => 1]);
        $unidades = $this->mapReportUnits($response);

        return app(PdfDownloadService::class)->download(
            'admin.reports.PDFitensdisp',
            compact('unidades'),
            'RelatorioEquipamentosDisponiveis.pdf'
        );
    }

    public function PDFItensInd()
    {
         $response = app(NodeApiClient::class)->getAsUser('admin/reports/units', ['state_id' => 2]);
         $unidades = $this->mapReportUnits($response);

        return app(PdfDownloadService::class)->download(
            'admin.reports.PDFitensind',
            compact('unidades'),
            'RelatorioEquipamentosIndisponiveis.pdf'
        );
    }

    public function PDFEstatisticas(Request $request)
    {
        $dataInicio = $request->input('dataInicioStats');
        $dataFim = $request->input('dataFimStats');
        if ($dataInicio == null || $dataFim == null) {
            return redirect()->back()->with('toast_error', 'Por favor, selecione as datas de início e fim!');
        }

        if ($dataInicio > $dataFim) {
            return redirect()->back()->with('toast_error', 'A data de início não pode ser posterior à data de fim!');
        }

        $response = app(NodeApiClient::class)->getAsUser('admin/reports/statistics', [
            'start_date' => $dataInicio,
            'end_date' => $dataFim,
        ]);
        $stats = $response['data'] ?? [];

        return app(PdfDownloadService::class)->download(
            'admin.reports.PDFestatisticas',
            compact('stats'),
            'RelatorioEstatisticas.pdf'
        );
    }

    public function ExcelRes(Request $request)
    {
        // Obter as datas de início e fim dos inputs
        $dataInicio = $request->input('dataInicio');
        $dataFim = $request->input('dataFim');

        // Verificar se as datas foram fornecidas
        if ($dataInicio == null || $dataFim == null) {
            return redirect()->back()->with('toast_error', 'Por favor, selecione as datas de início e fim!');
        }

        if ($dataInicio > $dataFim) {
            return redirect()->back()->with('toast_error', 'A data de início não pode ser posterior à data de fim!');
        }

        $response = app(NodeApiClient::class)->getAsUser('admin/reports/reservations', [
            'start_date' => $dataInicio,
            'end_date' => $dataFim,
        ]);
        $reservas = $this->mapReservationReport($response);

        $export = new class($reservas) implements FromView
        {
            protected $reservas;

            public function __construct($reservas)
            {
                $this->reservas = $reservas;
            }

            public function view(): View
            {
                return view('admin.reports.Excelres', [
                    'reservas' => $this->reservas,
                ]);
            }
        };

        // Formatando as datas para o nome do arquivo no formato dmy
        $dataInicioFormatted = date('dmY', strtotime($dataInicio));
        $dataFimFormatted = date('dmY', strtotime($dataFim));
        $fileName = 'RelatorioReservas_' . $dataInicioFormatted . '_to_' . $dataFimFormatted . '.xlsx';

        return Excel::download($export, $fileName);
    }

    public function ExcelResLia(Request $request)
    {
        // Obter as datas de início e fim dos inputs
        $dataInicio = $request->input('dataIniciolia');
        $dataFim = $request->input('dataFimlia');

        // Verificar se as datas foram fornecidas
        if ($dataInicio == null || $dataFim == null) {
            return redirect()->back()->with('toast_error', 'Por favor, selecione as datas de início e fim!');
        }

        if ($dataInicio > $dataFim) {
            return redirect()->back()->with('toast_error', 'A data de início não pode ser posterior à data de fim!');
        }

        $response = app(NodeApiClient::class)->getAsUser('admin/reports/lia-reservations', [
            'start_date' => $dataInicio,
            'end_date' => $dataFim,
        ]);
        $data = $response['data'] ?? null;
        if (!is_array($data) || !isset($data['reservations'], $data['users']) ||
            !is_array($data['reservations']) || !is_array($data['users'])) {
            throw new RuntimeException('A API Node devolveu dados inválidos para o relatório do Espaço LIA.');
        }
        $reservas = collect($data['reservations'])->map(function ($row) {
            return (object) $row;
        });
        $users = collect($data['users'])->map(function ($row) {
            return (object) $row;
        });

        $export = new class($reservas, $users) implements FromView
        {
            protected $reservas;
            protected $users;

            public function __construct($reservas, $users)
            {
                $this->reservas = $reservas;
                $this->users = $users;
            }

            public function view(): View
            {
                return view('admin.reports.Excelreslia', [
                    'reservas' => $this->reservas,
                    'users' => $this->users
                ]);
            }
        };

        // Formatando as datas para o nome do arquivo no formato dmy
        $dataInicioFormatted = date('dmY', strtotime($dataInicio));
        $dataFimFormatted = date('dmY', strtotime($dataFim));
        $fileName = 'RelatorioReservasLia_' . $dataInicioFormatted . '_to_' . $dataFimFormatted . '.xlsx';

        return Excel::download($export, $fileName);
    }

    private function mapReportUnits(array $response)
    {
        $rows = $response['data'] ?? null;
        if (!is_array($rows)) {
            throw new RuntimeException('A API Node devolveu dados inválidos para o relatório de unidades.');
        }

        return collect($rows)->map(function ($row) {
            if (!is_array($row) ||
                (!isset($row['item']) && !isset($row['kit'])) ||
                (isset($row['item']) && !is_array($row['item'])) ||
                (isset($row['kit']) && !is_array($row['kit']))) {
                throw new RuntimeException('A API Node devolveu uma unidade inválida para o relatório.');
            }

            foreach (['item', 'kit'] as $relation) {
                if (isset($row[$relation])) {
                    $row[$relation] = (object) $row[$relation];
                }
            }
            return (object) $row;
        });
    }

    private function mapReservationReport(array $response)
    {
        $rows = $response['data'] ?? null;
        if (!is_array($rows)) {
            throw new RuntimeException('A API Node devolveu dados inválidos para o relatório de reservas.');
        }

        return collect($rows)->map(function ($row) {
            if (!is_array($row)) {
                throw new RuntimeException('A API Node devolveu uma reserva inválida para o relatório.');
            }
            foreach (['user', 'costcenter', 'ciclica'] as $relation) {
                if (isset($row[$relation]) && is_array($row[$relation])) {
                    $row[$relation] = (object) $row[$relation];
                }
            }
            foreach (['itemReserves', 'kitReserves'] as $relation) {
                $entries = $row[$relation] ?? [];
                if (!is_array($entries)) {
                    throw new RuntimeException('A API Node devolveu linhas inválidas para o relatório de reservas.');
                }
                $row[$relation] = collect($entries)->map(function ($pivot) use ($relation) {
                    if (!is_array($pivot)) {
                        throw new RuntimeException('A API Node devolveu uma linha de material inválida para o relatório.');
                    }
                    $itemRelation = $relation === 'itemReserves' ? 'item' : 'kit';
                    $unitRelations = $relation === 'itemReserves' ? 'itemUnityReserves' : 'kitUnityReserves';
                    if (isset($pivot[$itemRelation]) && is_array($pivot[$itemRelation])) {
                        $pivot[$itemRelation] = (object) $pivot[$itemRelation];
                    }
                    $unitEntries = $pivot[$unitRelations] ?? [];
                    if (!is_array($unitEntries)) {
                        throw new RuntimeException('A API Node devolveu unidades inválidas para o relatório de reservas.');
                    }
                    $pivot[$unitRelations] = collect($unitEntries)->map(function ($unitReserve) use ($relation) {
                        if (!is_array($unitReserve)) {
                            throw new RuntimeException('A API Node devolveu uma unidade inválida para o relatório de reservas.');
                        }
                        $unitRelation = $relation === 'itemReserves' ? 'itemUnity' : 'kitUnity';
                        if (isset($unitReserve[$unitRelation]) && is_array($unitReserve[$unitRelation])) {
                            $unitReserve[$unitRelation] = (object) $unitReserve[$unitRelation];
                        }
                        return (object) $unitReserve;
                    });
                    return (object) $pivot;
                });
            }

            return (object) $row;
        });
    }
}