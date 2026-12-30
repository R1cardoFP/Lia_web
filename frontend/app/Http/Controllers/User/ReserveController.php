<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use App\Services\ReservaUtilizador;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ReserveController extends Controller
{
    public function index()
    {
        return $this->renderCartPage();
    }

    public function reserveInfo()
    {
        return $this->renderCartPage();
    }

    public function create(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d',
        ], [
            'start_date.required' => 'Indique a data de início.',
            'start_date.date_format' => 'A data de início deve ser válida.',
            'end_date.required' => 'Indique a data de fim.',
            'end_date.date_format' => 'A data de fim deve ser válida.',
        ]);

        if ($request->start_date > $request->end_date) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', 'A data de fim deve ser igual ou posterior à data de início.');
        }

        $ciclicaId = (int) $request->input('ciclica_id', 1);
        if (!$this->hasValidCyclicDay($request->start_date, $request->end_date, $ciclicaId)) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', 'O dia de semana selecionado não existe no período escolhido!');
        }

        $this->ensureCartInitialized();
        $reserve = session()->get('reserve', []);
        $reserve['start_date'] = $request->start_date;
        $reserve['end_date'] = $request->end_date;
        $reserve['ciclica_id'] = $ciclicaId;
        if ($request->filled('cost_center_id')) {
            $reserve['cost_center_id'] = $request->cost_center_id;
        }
        if ($request->has('description')) {
            $reserve['description'] = $request->description;
        }
        session()->put('reserve', $reserve);

        return redirect()->route('reserve.info')->with('toast_success', 'Período aplicado! O catálogo mostra agora o stock disponível nestas datas.');
    }

    public function addItem(Request $request, $id)
    {
        $quantidadeDesejada = (int) $request->input('quantity', 1);
        if ($quantidadeDesejada <= 0) {
            return $this->cartErrorResponse($request, 'Quantidade inválida!');
        }

        $this->ensureCartInitialized();

        try {
            $response = app(NodeApiClient::class)->get(
                'item/' . (int) $id,
                $this->periodQueryParameters()
            );
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            return $this->cartErrorResponse($request, $exception->getMessage());
        }

        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : null;
        if (!$data || !empty($data['is_kit'])) {
            abort(404);
        }

        if (!isset($data['price_day']) || !is_numeric($data['price_day'])) {
            return $this->cartErrorResponse($request, "O item '{$data['nome']}' não tem preço diário definido. Contacte o administrador.");
        }

        $itemId = (int) $data['id'];
        $existingItems = session()->get('reserve.items', []);
        $jaNoCarrinho = isset($existingItems[$itemId]) ? (int) $existingItems[$itemId]['quantity'] : 0;
        $totalAAdicionar = $jaNoCarrinho + $quantidadeDesejada;
        $maxDisponivel = (int) ($data['quantidade'] ?? 0);

        if ($totalAAdicionar > $maxDisponivel) {
            return $this->cartErrorResponse($request, 'Quantidade indisponível! Máximo disponível: ' . $maxDisponivel);
        }

        $existingItems[$itemId] = [
            'id' => $itemId,
            'name' => $data['nome'],
            'price_day' => (float) $data['price_day'],
            'image' => $data['image'] ?? null,
            'quantity' => $totalAAdicionar,
        ];

        session()->put('reserve.items', $existingItems);

        return $this->cartSuccessResponse(
            $request,
            "'{$data['nome']}' adicionado ao carrinho!",
            $totalAAdicionar,
            max(0, $maxDisponivel - $totalAAdicionar)
        );
    }

    public function addKit(Request $request, $id)
    {
        $quantidadeDesejada = (int) $request->input('quantity', 1);
        if ($quantidadeDesejada <= 0) {
            return $this->cartErrorResponse($request, 'Quantidade inválida!');
        }

        $this->ensureCartInitialized();

        try {
            $response = app(NodeApiClient::class)->get(
                'item/' . (int) $id,
                array_merge($this->periodQueryParameters(), ['tipo' => 'kit'])
            );
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 404) {
                abort(404);
            }
            return $this->cartErrorResponse($request, $exception->getMessage());
        }

        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : null;
        if (!$data || empty($data['is_kit'])) {
            abort(404);
        }

        if (!isset($data['price_day']) || !is_numeric($data['price_day'])) {
            return $this->cartErrorResponse($request, "O kit '{$data['nome']}' não tem preço diário definido. Contacte o administrador.");
        }

        $kitId = (int) $data['id'];
        $existingKits = session()->get('reserve.kits', []);
        $jaNoCarrinho = isset($existingKits[$kitId]) ? (int) $existingKits[$kitId]['quantity'] : 0;
        $totalAAdicionar = $jaNoCarrinho + $quantidadeDesejada;
        $maxDisponivel = (int) ($data['quantidade'] ?? 0);

        if ($totalAAdicionar > $maxDisponivel) {
            return $this->cartErrorResponse($request, 'Quantidade indisponível! Máximo disponível: ' . $maxDisponivel);
        }

        $existingKits[$kitId] = [
            'id' => $kitId,
            'name' => $data['nome'],
            'price_day' => (float) $data['price_day'],
            'image' => $data['image'] ?? null,
            'quantity' => $totalAAdicionar,
        ];

        session()->put('reserve.kits', $existingKits);

        return $this->cartSuccessResponse(
            $request,
            "'{$data['nome']}' adicionado ao carrinho!",
            $totalAAdicionar,
            max(0, $maxDisponivel - $totalAAdicionar)
        );
    }

    public function updateItem(Request $request, $id)
    {
        $items = session()->get('reserve.items', []);
        $itemId = (int) $id;
        if (!isset($items[$itemId])) {
            return redirect()->route('reserve.index');
        }

        $novaQtd = (int) $request->input('quantity', 0);
        if ($novaQtd <= 0) {
            unset($items[$itemId]);
            session()->put('reserve.items', $items);
            return redirect()->route('reserve.index')->with('toast_success', 'Item removido do carrinho.');
        }

        try {
            $response = app(NodeApiClient::class)->get('item/' . $itemId, $this->periodQueryParameters());
            $maxDisponivel = (int) ($response['data']['quantidade'] ?? 0);
            if ($novaQtd > $maxDisponivel) {
                return redirect()->route('reserve.index')->with('warning', 'Quantidade indisponível! Máximo disponível: ' . $maxDisponivel);
            }
        } catch (RuntimeException $exception) {
            return redirect()->route('reserve.index')->with('toast_error', $exception->getMessage());
        }

        $items[$itemId]['quantity'] = $novaQtd;
        session()->put('reserve.items', $items);

        return redirect()->route('reserve.index');
    }

    public function updateKit(Request $request, $id)
    {
        $kits = session()->get('reserve.kits', []);
        $kitId = (int) $id;
        if (!isset($kits[$kitId])) {
            return redirect()->route('reserve.index');
        }

        $novaQtd = (int) $request->input('quantity', 0);
        if ($novaQtd <= 0) {
            unset($kits[$kitId]);
            session()->put('reserve.kits', $kits);
            return redirect()->route('reserve.index')->with('toast_success', 'Kit removido do carrinho.');
        }

        try {
            $response = app(NodeApiClient::class)->get(
                'item/' . $kitId,
                array_merge($this->periodQueryParameters(), ['tipo' => 'kit'])
            );
            $maxDisponivel = (int) ($response['data']['quantidade'] ?? 0);
            if ($novaQtd > $maxDisponivel) {
                return redirect()->route('reserve.index')->with('warning', 'Quantidade indisponível! Máximo disponível: ' . $maxDisponivel);
            }
        } catch (RuntimeException $exception) {
            return redirect()->route('reserve.index')->with('toast_error', $exception->getMessage());
        }

        $kits[$kitId]['quantity'] = $novaQtd;
        session()->put('reserve.kits', $kits);

        return redirect()->route('reserve.index');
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

        return redirect()->route('reserve.index')->with('toast_success', 'Carrinho esvaziado com sucesso.');
    }

    public function confirmReserve(?Request $request = null)
    {
        $request = $request ?: request();

        $this->ensureCartInitialized();
        $reserve = session()->get('reserve', []);

        $startDate = $request->input('start_date', $reserve['start_date'] ?? null);
        $endDate = $request->input('end_date', $reserve['end_date'] ?? null);
        $description = $request->input('description', $reserve['description'] ?? null);
        $costCenterId = $request->input('cost_center_id', $reserve['cost_center_id'] ?? 1);
        $ciclicaId = (int) ($request->input('ciclica_id', $reserve['ciclica_id'] ?? 1) ?: 1);

        $reserve['start_date'] = $startDate;
        $reserve['end_date'] = $endDate;
        $reserve['description'] = $description;
        $reserve['cost_center_id'] = $costCenterId;
        $reserve['ciclica_id'] = $ciclicaId;
        session()->put('reserve', $reserve);

        if (!$this->hasCompleteProfile()) {
            return redirect()->route('reserve.index')->withInput()->with(
                'toast_error',
                'Para confirmar uma reserva, complete os dados do seu perfil.'
            );
        }

        if (!$description || !$startDate || !$endDate) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', 'Preencha as datas e o motivo da requisição.');
        }

        if ($startDate > $endDate) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', 'A data de fim deve ser igual ou posterior à data de início.');
        }

        if (!$this->hasValidCyclicDay($startDate, $endDate, $ciclicaId)) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', 'O dia de semana selecionado não existe no período escolhido!');
        }

        $kits = session()->get('reserve.kits', []);
        $items = session()->get('reserve.items', []);
        if (empty($kits) && empty($items)) {
            return redirect()->route('reserve.index')->withInput()->with('warning', 'Adicione pelo menos um kit ou um item ao carrinho antes de confirmar!');
        }

        try {
            $response = app(NodeApiClient::class)->postAsUser('reservas/criar', [
                // O browser envia cada mudança de linha com 2 caracteres, mas o maxlength só conta 1
                'description' => str_replace("\r\n", "\n", $description),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'cost_center_id' => $costCenterId,
                'ciclica_id' => $ciclicaId,
                'items' => array_values(array_map(function ($item) {
                    return ['id' => $item['id'], 'quantity' => $item['quantity']];
                }, $items)),
                'kits' => array_values(array_map(function ($kit) {
                    return ['id' => $kit['id'], 'quantity' => $kit['quantity']];
                }, $kits)),
            ], 60); // A API só responde depois de tentar enviar o email aos gestores
        } catch (RuntimeException $error) {
            return redirect()->route('reserve.index')->withInput()->with('toast_error', $error->getMessage());
        }

        // A partir daqui a reserva existe. O pedido fica na sessão para a página abrir mesmo que a API falhe a seguir
        session()->forget('reserve');
        session()->put('reserva_enviada', [
            'id' => $response['reserva_id'] ?? null,
            'warning' => $response['warning'] ?? null,
            'pedido' => $reserve,
        ]);

        return redirect()->route('reserve.enviado');
    }

    /**
     * Página "Pedido enviado". Só mostra o último pedido, por isso pode ser atualizada sem criar outro.
     */
    public function enviado()
    {
        $enviada = session('reserva_enviada');
        if (!$enviada) {
            return redirect()->route('perfil.reserves');
        }

        $reserva = null;
        if ($enviada['id']) {
            try {
                $reserva = ReservaUtilizador::uma($enviada['id']);
            } catch (Throwable $error) {
                // O pedido já foi aceite: um erro aqui não pode parecer que falhou
                Log::warning('Reserva ' . $enviada['id'] . ' criada, mas não foi possível ir buscar os dados: ' . $error->getMessage());
            }
        }

        // Se entretanto já foi decidida, a página certa é a do detalhe
        if ($reserva && !$reserva->pendente) {
            return redirect()->route('perfil.reserve', $reserva->id);
        }

        return view('user.reserve.enviado', [
            'reserva' => $reserva ?: ReservaUtilizador::doCarrinho($enviada['pedido']),
            'numero' => $enviada['id'],
            'aviso' => $enviada['warning'],
        ]);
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

    private function renderCartPage()
    {
        $client = app(NodeApiClient::class);
        $ciclicasResp = $client->getAsUser('ciclicas');
        $centrosResp = $client->getAsUser('centros-custo');

        $ciclicas = collect(isset($ciclicasResp['data']) ? $ciclicasResp['data'] : [])->map(function ($row) {
            return (object) $row;
        });
        $costCenters = collect(isset($centrosResp['data']) ? $centrosResp['data'] : [])->map(function ($row) {
            return (object) $row;
        });

        return view('user.reserve.info', [
            'ciclicas' => $ciclicas,
            'costCenters' => $costCenters,
            'hasCompleteProfile' => $this->hasCompleteProfile(),
        ]);
    }

    private function hasCompleteProfile()
    {
        $user = Auth::user();
        $phone = trim((string) ($user->phone ?? ''));
        $course = trim((string) ($user->curso ?? ''));
        $identifier = trim((string) ($user->n_aluno ?? ''));
        $userType = trim((string) ($user->tipo_user ?? ''));
        $requiresStudentFields = $userType === '1';

        return preg_match('/^\d{9}$/', $phone) === 1
            && in_array($userType, ['1', '2', '3', '4'], true)
            && (!$requiresStudentFields || ($course !== '' && $identifier !== ''))
            && (int) $user->user_type_id !== 6;
    }

    private function ensureCartInitialized()
    {
        if (!session()->has('reserve') || !is_array(session('reserve'))) {
            session()->put('reserve', [
                'user_id' => Auth::id(),
                'start_date' => null,
                'end_date' => null,
                'description' => null,
                'cost_center_id' => 1,
                'ciclica_id' => 1,
                'cost' => 0,
                'items' => [],
                'kits' => [],
            ]);
        }
    }

    private function periodQueryParameters()
    {
        $startDate = session('reserve.start_date');
        $endDate = session('reserve.end_date');
        if (!$startDate || !$endDate) {
            return [];
        }

        return [
            'start_date' => Carbon::parse($startDate)->format('Y-m-d'),
            'end_date' => Carbon::parse($endDate)->format('Y-m-d'),
            'ciclica_id' => (int) (session('reserve.ciclica_id') ?: 1),
        ];
    }

    private function hasValidCyclicDay($startDate, $endDate, $ciclicaId)
    {
        if ((int) $ciclicaId <= 1) {
            return true;
        }
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        for ($date = $start->copy(); $date <= $end; $date->addDay()) {
            if ($date->dayOfWeek === ((int) $ciclicaId - 2)) {
                return true;
            }
        }
        return false;
    }

    private function totalCartUnits()
    {
        $total = 0;
        foreach (session()->get('reserve.items', []) as $item) {
            $total += (int) ($item['quantity'] ?? 0);
        }
        foreach (session()->get('reserve.kits', []) as $kit) {
            $total += (int) ($kit['quantity'] ?? 0);
        }
        return $total;
    }

    private function cartSuccessResponse(Request $request, $message, $lineQuantity, $remaining)
    {
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'cart_count' => $this->totalCartUnits(),
                'line_quantity' => $lineQuantity,
                'remaining' => $remaining,
            ]);
        }

        return back()->with('toast_success', $message);
    }

    private function cartErrorResponse(Request $request, $message)
    {
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'cart_count' => $this->totalCartUnits(),
            ], 422);
        }

        return back()->with('warning', $message);
    }
}
