<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class ReserveController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 6) {
            return redirect()->route('perfil.index')->with('toast_error', 'Atualize o seu perfíl antes de criar uma reserva!');
        }

        $client = app(NodeApiClient::class);
        $ciclicasResp = $client->getAsUser('ciclicas');
        $centrosResp = $client->getAsUser('centros-custo');

        $ciclicas = collect(isset($ciclicasResp['data']) ? $ciclicasResp['data'] : [])->map(function ($row) {
            return (object) $row;
        });
        $costCenters = collect(isset($centrosResp['data']) ? $centrosResp['data'] : [])->map(function ($row) {
            return (object) $row;
        });

        return view('user.reserve.create', [
            'ciclica' => $ciclicas,
            'costCenters' => $costCenters,
        ]);
    }

    public function create(Request $request)
    {
        $request->validate([
            'description' => 'required',
            'start_date' => 'required',
            'end_date' => 'required',
        ], [
            'description.required' => 'Necessita de uma razão para efetuar a reserva',
            'start_date.required' => 'Data de inicio da reserva é necessaria',
            'end_date.required' => 'Data de fim da reserva é necessaria',
        ]);

        if ($request->start_date > $request->end_date) {
            return redirect()->route('reserve.index')->with('toast_error', 'As datas escolhidas não são válidas!');
        }

        $ciclicaId = (int) $request->input('ciclica_id', 1);

        if ($ciclicaId > 1) {
            $startDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
            $periodoDatas = [];

            for ($date = $startDate->copy(); $date <= $endDate; $date->addDay()) {
                if ($date->dayOfWeek === ($ciclicaId - 2)) {
                    $periodoDatas[] = $date->format('Y-m-d');
                }
            }

            if (empty($periodoDatas)) {
                return redirect()->back()->withInput()->with('toast_error', 'O dia de semana selecionado não existe no período escolhido!');
            }
        }

        $reserve = [
            'user_id' => Auth::id(),
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'description' => $request->description,
            'cost_center_id' => $request->cost_center_id,
            'ciclica_id' => $request->ciclica_id,
            'cost' => 0,
            'kits' => [],
            'delivery_date' => null,
            'return_date' => null,
        ];

        session()->put('reserve', $reserve);

        return redirect()->route('reserve.info')->with('toast_success', 'Reserva iniciada!');
    }

    public function reserveInfo()
    {
        return view('user.reserve.info');
    }

    public function addItem(Request $request, $id)
    {
        if (!session()->has('reserve')) {
            return redirect()->route('reserve.index')->with('warning', 'Deve iniciar uma reserva para poder adicionar itens!');
        }

        $quantidadeDesejada = (int) $request->input('quantity', 1);
        if ($quantidadeDesejada <= 0) {
            return back()->with('warning', 'Quantidade inválida!');
        }

        try {
            $response = app(NodeApiClient::class)->get('item/' . (int) $id, [
                'start_date' => Carbon::parse(session()->get('reserve.start_date'))->format('Y-m-d'),
                'end_date' => Carbon::parse(session()->get('reserve.end_date'))->format('Y-m-d'),
                'ciclica_id' => (int) session()->get('reserve.ciclica_id', 1),
            ]);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            return back()->with('toast_error', $exception->getMessage());
        }

        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : null;
        if (!$data || !empty($data['is_kit'])) {
            abort(404);
        }

        if (!isset($data['price_day']) || !is_numeric($data['price_day'])) {
            return back()->with('toast_error', "O item '{$data['nome']}' não tem preço diário definido. Contacte o administrador.");
        }

        $itemId = (int) $data['id'];
        $existingItems = session()->get('reserve.items', []);
        $jaNoCarrinho = isset($existingItems[$itemId]) ? (int) $existingItems[$itemId]['quantity'] : 0;
        $totalAAdicionar = $jaNoCarrinho + $quantidadeDesejada;
        $minimoDisponivelNoPeriodo = (int) ($data['quantidade'] ?? 0);

        if ($totalAAdicionar > $minimoDisponivelNoPeriodo) {
            return back()->with('warning', 'Quantidade indisponível! Máximo livre neste período: ' . $minimoDisponivelNoPeriodo);
        }

        $existingItems[$itemId] = [
            'id' => $itemId,
            'name' => $data['nome'],
            'price' => (float) $data['price_day'],
            'quantity' => $totalAAdicionar,
        ];

        session()->put('reserve.items', $existingItems);
        return back()->with('toast_success', 'Item adicionado!');
    }

    public function addKit(Request $request, $id)
    {
        if (!session()->has('reserve')) {
            return redirect()->route('reserve.index')->with('warning', 'Deve iniciar uma reserva para poder adicionar kits!');
        }

        $quantidadeDesejada = (int) $request->input('quantity', 1);
        if ($quantidadeDesejada <= 0) {
            return back()->with('warning', 'Quantidade inválida!');
        }

        try {
            $response = app(NodeApiClient::class)->get('item/' . (int) $id, [
                'tipo' => 'kit',
                'start_date' => Carbon::parse(session()->get('reserve.start_date'))->format('Y-m-d'),
                'end_date' => Carbon::parse(session()->get('reserve.end_date'))->format('Y-m-d'),
                'ciclica_id' => (int) session()->get('reserve.ciclica_id', 1),
            ]);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            return back()->with('toast_error', $exception->getMessage());
        }

        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : null;
        if (!$data || empty($data['is_kit'])) {
            abort(404);
        }

        if (!isset($data['price_day']) || !is_numeric($data['price_day'])) {
            return back()->with('toast_error', "O kit '{$data['nome']}' não tem preço diário definido. Contacte o administrador.");
        }

        $kitId = (int) $data['id'];
        $existingKits = session()->get('reserve.kits', []);
        $jaNoCarrinho = isset($existingKits[$kitId]) ? (int) $existingKits[$kitId]['quantity'] : 0;
        $totalAAdicionar = $jaNoCarrinho + $quantidadeDesejada;
        $minimoDisponivelNoPeriodo = (int) ($data['quantidade'] ?? 0);

        if ($totalAAdicionar > $minimoDisponivelNoPeriodo) {
            return back()->with('warning', 'Quantidade indisponível! Máximo livre neste período: ' . $minimoDisponivelNoPeriodo);
        }

        $existingKits[$kitId] = [
            'id' => $kitId,
            'name' => $data['nome'],
            'price_day' => (float) $data['price_day'],
            'quantity' => $totalAAdicionar,
        ];

        session()->put('reserve.kits', $existingKits);
        return back()->with('toast_success', 'Kit adicionado!');
    }

    public function removeKit($id)
    {
        $kits = session()->get('reserve.kits', []);
        if (isset($kits[$id])) {
            unset($kits[$id]);
            session()->put('reserve.kits', $kits);
        }

        return back()->with('toast_success', 'Kit removido!');
    }

    public function removeItem($id)
    {
        $items = session()->get('reserve.items', []);
        if (isset($items[$id])) {
            unset($items[$id]);
            session()->put('reserve.items', $items);
        }

        return back()->with('toast_success', 'Item removido!');
    }

    public function cancelReserve()
    {
        if (session()->has('reserve')) {
            session()->forget('reserve');
        }

        return redirect()->route('reserve.index')->with('success', 'A reserva foi cancelada com sucesso!');
    }

    public function confirmReserve()
    {
        if (!session()->has('reserve')) {
            return redirect()->route('reserve.index')->with('toast_error', 'Não existe uma reserva em preparação.');
        }

        $kits = session()->get('reserve.kits', []);
        $items = session()->get('reserve.items', []);
        if (empty($kits) && empty($items)) {
            return back()->with('warning', 'Adicione pelo menos um kit ou um item à reserva para poder concluir!');
        }

        try {
            $response = app(NodeApiClient::class)->postAsUser('reservas/criar', [
                'description' => session()->get('reserve.description'),
                'start_date' => session()->get('reserve.start_date'),
                'end_date' => session()->get('reserve.end_date'),
                'cost_center_id' => session()->get('reserve.cost_center_id'),
                'ciclica_id' => session()->get('reserve.ciclica_id') ?: 1,
                'items' => array_values(array_map(function ($item) {
                    return ['id' => $item['id'], 'quantity' => $item['quantity']];
                }, $items)),
                'kits' => array_values(array_map(function ($kit) {
                    return ['id' => $kit['id'], 'quantity' => $kit['quantity']];
                }, $kits)),
            ]);
        } catch (RuntimeException $error) {
            return back()->with('toast_error', $error->getMessage());
        }

        session()->forget('reserve');

        $redirect = redirect()->route('home')->with('success', $response['message'] ?? 'Reserva efetuada com sucesso!');
        if (!empty($response['warning'])) {
            $redirect->with('warning', $response['warning']);
        }

        return $redirect;
    }

    public function cancelarMinhaReserva($id)
    {
        try {
            $response = app(NodeApiClient::class)->postAsUser('reservas/' . (int) $id . '/cancelar', []);
        } catch (RuntimeException $error) {
            return back()->with('toast_error', $error->getMessage());
        }

        return back()->with('toast_success', $response['message'] ?? 'Reserva cancelada com sucesso.');
    }
}
