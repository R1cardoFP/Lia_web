<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Kit;
use App\Models\KitUnity;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\NodeApiClient;

class KitsController extends Controller
{
    // Rota base (/kits) redireciona para a lógica de ver todos
    public function index(Request $request)
    {
        return $this->disponivel($request);
    }

    // 1. PÁGINA: TODOS OS KITS
    public function all(Request $request)
    {
        $kits = $this->getKitsDoNode($request->search, 'all');

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($kits));
        }

        return view('user.kits.listAll', ['kits' => $kits]);
    }

    // 2. PÁGINA: KITS DISPONÍVEIS
    public function disponivel(Request $request)
    {
        $kits = $this->getKitsDoNode($request->search, 'available');

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($kits));
        }

        return view('user.kits.listDisp', ['kits' => $kits]);
    }

    // 3. PÁGINA: KITS INDISPONÍVEIS
    public function indisponivel(Request $request)
    {
        $kits = $this->getKitsDoNode($request->search, 'unavailable');

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($kits));
        }

        return view('user.kits.listIndisp', ['kits' => $kits]);
    }


    /**
     * Carrega as listagens e a disponibilidade dos kits através da API Node.
     */
    private function getKitsDoNode($search = null, $filter = 'all')
    {
        $parameters = [
            'categoria_id' => 'Kits',
            'search' => $search ?? '',
        ];
        $reserve = session('reserve');
        $startDate = data_get($reserve, 'start_date');
        $endDate = data_get($reserve, 'end_date');
        if ($startDate && $endDate) {
            $parameters['start_date'] = Carbon::parse($startDate)->format('Y-m-d');
            $parameters['end_date'] = Carbon::parse($endDate)->format('Y-m-d');
            $parameters['ciclica_id'] = data_get($reserve, 'ciclica_id', 1);
        }

        $response = app(NodeApiClient::class)->getCatalog($parameters);
        $items = $response['data']['itens'] ?? [];

        return collect($items)->filter(function ($kit) use ($filter) {
            $available = (int) ($kit['item_unities_count'] ?? 0);
            return $filter === 'available' ? $available > 0
                : ($filter === 'unavailable' ? $available <= 0 : true);
        })->map(function ($kit) {
            $kit['quantidade_disponivel'] = (int) ($kit['item_unities_count'] ?? 0);
            return (object) $kit;
        })->values();
    }

    /**
     * MOTOR CENTRAL: Busca o stock filtrando por pesquisa, disponibilidade e calendário
     */
    private function getKitsComStockFiltrado($search = null, $filter = 'all')
    {
        // 1. Inicia a pesquisa pela base de dados
        $query = Kit::query();
        if ($search) {
            $query->where('name', 'LIKE', '%' . $search . '%');
        }
        $kits = $query->get();

        $periodoDatas = [];
        $reservasOcupantes = collect();

        // 2. Só fazemos contas de calendário se houver uma reserva iniciada
        if (session()->has('reserve')) {
            $startDate = Carbon::parse(session()->get('reserve.start_date'));
            $endDate = Carbon::parse(session()->get('reserve.end_date'));
            $sessionCiclicaId = (int) session()->get('reserve.ciclica_id', 1);

            for ($date = $startDate->copy(); $date <= $endDate; $date->addDay()) {
                if ($sessionCiclicaId === 1 || $date->dayOfWeek === ($sessionCiclicaId - 2)) {
                    $periodoDatas[] = [
                        'data' => $date->format('Y-m-d'),
                        'dayOfWeek' => $date->dayOfWeek
                    ];
                }
            }

            $reservasOcupantes = DB::table('kit_reserve')
                ->join('reserves', 'kit_reserve.reserve_id', '=', 'reserves.id')
                ->whereIn('reserves.reserve_state_id', [1, 2, 4, 7])
                ->where(function ($q) use ($startDate, $endDate) {
                    $q->whereBetween('reserves.start_date', [$startDate, $endDate])
                      ->orWhereBetween('reserves.end_date', [$startDate, $endDate])
                      ->orWhere(function ($sub) use ($startDate, $endDate) {
                          $sub->where('reserves.start_date', '<=', $startDate)
                              ->where('reserves.end_date', '>=', $endDate);
                      });
                })
                ->select('kit_reserve.kit_id', 'reserves.start_date', 'reserves.end_date', 'kit_reserve.quantity', 'reserves.ciclica_id')
                ->get();
        }

        // 3. Verifica quantas unidades físicas existem no laboratório que não estejam avariadas
        $totaisUnidades = KitUnity::where('kit_unity_state_id', 1)
            ->select('kit_id', DB::raw('count(*) as total'))
            ->groupBy('kit_id')
            ->pluck('total', 'kit_id');

        // 4. Lógica de Filtragem Master
        $kits = $kits->filter(function ($kit) use ($periodoDatas, $reservasOcupantes, $totaisUnidades, $filter) {
            $totalFisico = $totaisUnidades->get($kit->id, 0);
            $minimoDisponivelNoPeriodo = $totalFisico;

            // Se houver uma reserva, faz o desconto de equipamentos diário
            if ($totalFisico > 0 && !empty($periodoDatas)) {
                foreach ($periodoDatas as $pData) {
                    $dia = $pData['data'];
                    $diaSemanaAtual = $pData['dayOfWeek'];
                    $ocupadosHoje = 0;

                    foreach ($reservasOcupantes as $reserva) {
                        if ($reserva->kit_id == $kit->id && $dia >= $reserva->start_date && $dia <= $reserva->end_date) {
                            if ((int)$reserva->ciclica_id === 1) {
                                $ocupadosHoje += $reserva->quantity;
                            } else {
                                $diaSemanaReservaAntiga = (int)$reserva->ciclica_id - 2;
                                if ($diaSemanaAtual === $diaSemanaReservaAntiga) {
                                    $ocupadosHoje += $reserva->quantity;
                                }
                            }
                        }
                    }

                    $disponivelHoje = $totalFisico - $ocupadosHoje;
                    if ($disponivelHoje < $minimoDisponivelNoPeriodo) {
                        $minimoDisponivelNoPeriodo = $disponivelHoje;
                    }
                }
            } elseif ($totalFisico <= 0) {
                $minimoDisponivelNoPeriodo = 0;
            }

            $kit->quantidade_disponivel = $minimoDisponivelNoPeriodo;

            // Retorna consoante a página em que estamos (Disponível, Indisponível ou Todos)
            if ($filter === 'available') {
                return $minimoDisponivelNoPeriodo > 0;
            } elseif ($filter === 'unavailable') {
                return $minimoDisponivelNoPeriodo <= 0;
            }
            return true;
        });

        return $kits;
    }

    /**
     * Função auxiliar para desenhar o HTML durante a Pesquisa AJAX
     */
    private function gerarHtmlParaPesquisa($kits)
    {
        $output = '';

        if ($kits->count() > 0) {
            $hasDates = !empty(session('reserve.start_date')) && !empty(session('reserve.end_date'));
            foreach ($kits as $kit) {
                $txtDisponivel = $hasDates ? ' (Disp: ' . $kit->quantidade_disponivel . ')' : '';
                $imageHtml = view('user.partials.catalog-image', [
                    'image' => $kit->image,
                    'alt' => $kit->name,
                ])->render();
                $actionsHtml = view('user.partials.catalog-card-actions', [
                    'detailUrl' => url('/kit/' . $kit->id),
                    'addUrl' => route('kit.add', ['id' => $kit->id]),
                    'availableQty' => $kit->quantidade_disponivel ?? 0,
                    'priceDay' => $kit->price_day ?? null,
                ])->render();

                $output .= '<div class="col mb-5">
                    <div class="card h-100" id="kit">
                        ' . $imageHtml . '
                        <div class="card-body p-4">
                            <div class="text-center">
                                <h5 class="fw-bolder">' . htmlspecialchars($kit->name) . $txtDisponivel . '</h5>
                                <h6>' . htmlspecialchars($kit->description) . '</h6>
                                ' . number_format($kit->price_day, 2, ',', '.') . ' € / dia
                            </div>
                        </div>
                        <div class="card-footer p-4 pt-0 border-top-0 bg-transparent">
                            ' . $actionsHtml . '
                        </div>
                    </div>
                </div>';
            }
        } else {
            // Desenha aquele ecrã de aviso profissional se não encontrar nada na barra de pesquisa!
            $output = '<div class="col-12 text-center" style="margin-top: 80px; margin-bottom: 80px;">
                <i class="fas fa-search fa-4x text-muted mb-3"></i>
                <h3 class="text-muted font-weight-bold">Sem Resultados</h3>
                <p class="text-muted" style="font-size: 1.1rem;">Não encontrámos nenhum Kit com esse nome.</p>
            </div>';
        }

        return $output;
    }
    
    // Mostra os detalhes individuais de 1 Kit
    public function show($id)
    {
        $client = app(NodeApiClient::class);
        $parameters = array_merge($this->reservationParameters(), ['tipo' => 'kit']);
        try {
            $response = $client->get('item/' . $id, $parameters);
        } catch (\RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            throw $exception;
        }

        $data = $response['data'] ?? null;
        if (!is_array($data) || empty($data['is_kit'])) {
            abort(404);
        }

        $kit = (object) [
            'id' => $data['id'],
            'name' => $data['nome'] ?? '',
            'description' => $data['acessorios'] ?? '',
            'image' => $data['image'] ?? null,
            'price_day' => $data['price_day'] ?? 0,
        ];
        $availability = $client->get('item/' . $id . '/datas-esgotadas', [
            'tipo' => 'kit',
        ]);
        $availabilityData = $availability['data'] ?? [];
        $kitUnityExemplo = (object) [
            'itemUnities' => collect($data['componentes'] ?? [])->map(function ($component) {
                return (object) [
                    'item' => (object) [
                        'nome' => $component['nome'] ?? '',
                        'model' => $component['model'] ?? null,
                    ],
                ];
            }),
        ];

        return view('user.kits.info', [
            'kit' => $kit,
            'kitCount' => (int) ($availabilityData['total'] ?? 0),
            'quantidadeDisponivel' => (int) ($data['quantidade'] ?? 0),
            'reservas' => $this->formatExhaustedDates($availabilityData['dias'] ?? []),
            'kitUnityExemplo' => $kitUnityExemplo,
        ]);
    }

    private function reservationParameters()
    {
        $reserve = session('reserve');
        $startDate = data_get($reserve, 'start_date');
        $endDate = data_get($reserve, 'end_date');
        if (!$startDate || !$endDate) {
            return [];
        }

        return [
            'start_date' => Carbon::parse($startDate)->format('Y-m-d'),
            'end_date' => Carbon::parse($endDate)->format('Y-m-d'),
            'ciclica_id' => data_get($reserve, 'ciclica_id', 1),
        ];
    }

    private function formatExhaustedDates(array $days)
    {
        $reservas = [];
        foreach ($days as $date => $availability) {
            if (empty($availability['esgotado'])) {
                continue;
            }

            $formattedDate = Carbon::parse($date)->format('d/m/Y');
            $reservas[] = [
                'start_date' => $formattedDate,
                'end_date' => $formattedDate,
                'ciclica_id' => 1,
            ];
        }

        return $reservas;
    }
}