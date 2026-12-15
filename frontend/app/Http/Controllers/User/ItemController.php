<?php

namespace App\Http\Controllers\User;

use App\Models\Item;
use App\Models\ItemReserve;
use App\Models\Kit;
use App\Models\KitReserve;
use App\Models\Reserve;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\ItemUnity;
use Carbon\Carbon;
use App\Services\NodeApiClient;


class ItemController extends Controller
{
    public function index(Request $request, $id)
    {
        return $this->disponivel($request, $id);
    }

    // 1. PÁGINA: TODOS OS ITENS
    public function all(Request $request, $id)
    {
        $catalog = $this->getItensDoNode($id, $request->search, 'all');
        $items = $catalog['items'];
        $category = $catalog['category'];

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($items));
        }

        return view('user.itens.listAll', [
            'itens' => $items,
            'category' => $category
        ]);
    }

    // 2. PÁGINA: ITENS DISPONÍVEIS
    public function disponivel(Request $request, $id)
    {
        $catalog = $this->getItensDoNode($id, $request->search, 'available');
        $items = $catalog['items'];
        $category = $catalog['category'];

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($items));
        }

        return view('user.itens.listDisp', [
            'itens' => $items,
            'category' => $category
        ]);
    }

    // 3. PÁGINA: ITENS INDISPONÍVEIS
    public function indisponivel(Request $request, $id)
    {
        $catalog = $this->getItensDoNode($id, $request->search, 'unavailable');
        $items = $catalog['items'];
        $category = $catalog['category'];

        if ($request->ajax()) {
            return response()->json($this->gerarHtmlParaPesquisa($items));
        }

        return view('user.itens.listIndisp', [
            'itens' => $items,
            'category' => $category
        ]);
    }


    /**
     * Carrega as listagens e a disponibilidade através da API Node.
     */
    private function getItensDoNode($categoriaId, $search = null, $filter = 'all')
    {
        $parameters = [
            'categoria_id' => $categoriaId,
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
        $data = $response['data'] ?? [];
        $category = collect($data['categorias'] ?? [])
            ->first(function ($item) use ($categoriaId) {
                return (int) $item['id'] === (int) $categoriaId;
            });
        if (!$category) {
            abort(404);
        }

        $items = collect($data['itens'] ?? [])->filter(function ($item) use ($filter) {
            $available = (int) ($item['item_unities_count'] ?? 0);
            return $filter === 'available' ? $available > 0
                : ($filter === 'unavailable' ? $available <= 0 : true);
        })->map(function ($item) {
            $item['quantidade_disponivel'] = (int) ($item['item_unities_count'] ?? 0);
            return (object) $item;
        })->values();

        return [
            'items' => $items,
            'category' => (object) $category,
        ];
    }

    /**
     * MOTOR CENTRAL: Busca o stock filtrando por pesquisa, disponibilidade e calendário
     */
    private function getItensComStockFiltrado($categoria_id, $search = null, $filter = 'all')
    {
        $query = Item::where('categoria_id', '=', $categoria_id)
            ->whereHas('itemUnities', function ($q) {
                $q->where('item_unity_state_id', 1);
            });

        if ($search) {
            $query->where('nome', 'LIKE', '%' . $search . '%');
        }

        $items = $query->get();

        $periodoDatas = [];
        $reservasOcupantes = collect();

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

            $reservasOcupantes = DB::table('item_reserve')
                ->join('reserves', 'item_reserve.reserve_id', '=', 'reserves.id')
                ->whereIn('reserves.reserve_state_id', [1, 2, 4, 7])
                ->where(function ($q) use ($startDate, $endDate) {
                    $q->whereBetween('reserves.start_date', [$startDate, $endDate])
                      ->orWhereBetween('reserves.end_date', [$startDate, $endDate])
                      ->orWhere(function ($sub) use ($startDate, $endDate) {
                          $sub->where('reserves.start_date', '<=', $startDate)
                              ->where('reserves.end_date', '>=', $endDate);
                      });
                })
                ->select('item_reserve.item_id', 'reserves.start_date', 'reserves.end_date', 'item_reserve.quantity', 'reserves.ciclica_id')
                ->get();
        }

        $totaisUnidades = DB::table('item_unity')
            ->where('item_unity_state_id', 1)
            ->select('item_id', DB::raw('count(*) as total'))
            ->groupBy('item_id')
            ->pluck('total', 'item_id');

        $items = $items->filter(function ($item) use ($periodoDatas, $reservasOcupantes, $totaisUnidades, $filter) {
            $totalFisico = $totaisUnidades->get($item->id, 0);
            $minimoDisponivelNoPeriodo = $totalFisico;

            if ($totalFisico > 0 && !empty($periodoDatas)) {
                foreach ($periodoDatas as $pData) {
                    $dia = $pData['data'];
                    $diaSemanaAtual = $pData['dayOfWeek'];
                    $ocupadosHoje = 0;

                    foreach ($reservasOcupantes as $reserva) {
                        if ($reserva->item_id == $item->id && $dia >= $reserva->start_date && $dia <= $reserva->end_date) {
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

            $item->quantidade_disponivel = $minimoDisponivelNoPeriodo;

            if ($filter === 'available') {
                return $minimoDisponivelNoPeriodo > 0;
            } elseif ($filter === 'unavailable') {
                return $minimoDisponivelNoPeriodo <= 0;
            }
            return true;
        });

        return $items;
    }

    /**
     * Função auxiliar para desenhar o HTML durante a Pesquisa AJAX
     */
    private function gerarHtmlParaPesquisa($items)
    {
        $output = '';

        if ($items->count() > 0) {
            $hasDates = !empty(session('reserve.start_date')) && !empty(session('reserve.end_date'));
            foreach ($items as $item) {
                $txtDisponivel = $hasDates ? ' (Disp: ' . $item->quantidade_disponivel . ')' : '';
                $imageHtml = view('user.partials.catalog-image', [
                    'image' => $item->image,
                    'alt' => $item->nome,
                ])->render();
                $actionsHtml = view('user.partials.catalog-card-actions', [
                    'detailUrl' => url('/item/' . $item->id),
                    'addUrl' => route('item.add', ['id' => $item->id]),
                    'availableQty' => $item->quantidade_disponivel ?? 0,
                    'priceDay' => $item->price_day ?? null,
                ])->render();

                $output .= '<div class="col mb-5">
                    <div class="card h-100 kit-card" id="item">
                        ' . $imageHtml . '
                        <div class="card-body p-4">
                            <div class="text-center">
                                <h5 class="fw-bolder">' . htmlspecialchars($item->nome) . $txtDisponivel . '</h5>
                                <h6>' . htmlspecialchars($item->observation ?? '') . '</h6>
                                ' . number_format($item->price_day, 2, ',', '.') . ' € / dia
                            </div>
                        </div>
                        <div class="card-footer p-4 pt-0 border-top-0 bg-transparent">
                            ' . $actionsHtml . '
                        </div>
                    </div>
                </div>';
            }
        } else {
            $output = '<div class="col-12 text-center" style="margin-top: 80px; margin-bottom: 80px;">
                <i class="fas fa-camera-slash fa-4x text-muted mb-3"></i>
                <h3 class="text-muted font-weight-bold">Sem Resultados</h3>
                <p class="text-muted" style="font-size: 1.1rem;">Não encontrámos nenhum item com esse nome nesta categoria.</p>
            </div>';
        }

        return $output;
}       


    public function show($id)
    {
        $client = app(NodeApiClient::class);
        $parameters = $this->reservationParameters();
        try {
            $response = $client->get('item/' . $id, $parameters);
        } catch (\RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            throw $exception;
        }

        $data = $response['data'] ?? null;
        if (!is_array($data) || !empty($data['is_kit'])) {
            abort(404);
        }

        $item = (object) [
            'id' => $data['id'],
            'categoria_id' => $data['categoria_id'] ?? null,
            'nome' => $data['nome'] ?? '',
            'model' => $data['model'] ?? null,
            'image' => $data['image'] ?? null,
            'observation' => $data['observacao'] ?? null,
            'acessorio' => $data['acessorios'] ?? null,
            'price_day' => $data['price_day'] ?? 0,
            'itemCategorie' => (object) [
                'description' => $data['categoria'] ?? 'Geral',
            ],
        ];

        $availability = $client->get('item/' . $id . '/datas-esgotadas', [
            'tipo' => 'item',
        ]);
        $availabilityData = $availability['data'] ?? [];

        return view('user.itens.info', [
            'item' => $item,
            'itemCount' => (int) ($availabilityData['total'] ?? 0),
            'quantidadeDisponivel' => (int) ($data['quantidade'] ?? 0),
            'reservas' => $this->formatExhaustedDates($availabilityData['dias'] ?? []),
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