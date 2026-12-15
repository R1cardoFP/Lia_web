<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Exceptions\NodeApiException;
use App\Services\NodeApiClient;
use App\Services\PdfDownloadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReserveController extends Controller
{
    private function isAdmin()
    {
        return Auth::check() && in_array((int) Auth::user()->user_type_id, [1, 2], true);
    }

    private function hydrate($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $keys = array_keys($value);
        if ($value === [] || $keys === range(0, count($value) - 1)) {
            return array_map([$this, 'hydrate'], $value);
        }

        $object = new \stdClass();
        foreach ($value as $key => $item) {
            $object->{$key} = $this->hydrate($item);
        }

        return $object;
    }

    private function listReserves($filter, $view)
    {
        if (!$this->isAdmin()) {
            return redirect('/');
        }

        $response = app(NodeApiClient::class)->getAsUser('admin/reservas', ['filter' => $filter]);
        $reserves = collect($this->hydrate($response['data'] ?? []));

        return view($view, ['reserves' => $reserves]);
    }

    public function all()
    {
        return $this->listReserves('all', 'admin.reserves.all');
    }

    public function pending()
    {
        return $this->listReserves('pending', 'admin.reserves.pending');
    }

    public function delayed()
    {
        return $this->listReserves('delayed', 'admin.reserves.delayed');
    }

    public function ongoing()
    {
        return $this->listReserves('ongoing', 'admin.reserves.ongoing');
    }

    public function unauthorized()
    {
        return $this->listReserves('unauthorized', 'admin.reserves.unauthorized');
    }

    public function completed()
    {
        return $this->listReserves('completed', 'admin.reserves.completed');
    }

    public function show($id)
    {
        if (!$this->isAdmin()) {
            return redirect('/');
        }

        $data = app(NodeApiClient::class)->getAsUser('admin/reservas/' . (int) $id)['data'] ?? [];
        $data = $this->hydrate($data);

        return view('admin.reserves.show', [
            'reserve' => $data->reserve,
            'reserve_kits' => collect($data->reserve_kits ?? []),
            'reserve_itens' => collect($data->reserve_itens ?? []),
            'kits' => collect($data->kits ?? []),
            'itens' => collect($data->itens ?? []),
        ]);
    }

    public function PDFDownload($id)
    {
        if (!$this->isAdmin()) {
            return redirect('/');
        }

        $data = app(NodeApiClient::class)->getAsUser('admin/reservas/' . (int) $id)['data'] ?? [];
        $data = $this->hydrate($data);
        return app(PdfDownloadService::class)->download('admin.reserves.PDF', [
            'reserve' => $data->reserve,
            'reserve_kits' => collect($data->reserve_kits ?? []),
            'kits' => collect($data->kits ?? []),
            'reserve_itens' => collect($data->reserve_itens ?? []),
            'itens' => collect($data->itens ?? []),
        ], 'Requisicao.pdf');
    }

    private function runAction($id, $action, array $payload = [], $success = null, $failureRedirect = null)
    {
        if (!$this->isAdmin()) {
            return redirect('/');
        }

        try {
            $response = app(NodeApiClient::class)->postAsUser(
                'admin/reservas/' . (int) $id . '/' . $action,
                $payload
            );
            $message = $success ?: ($response['message'] ?? 'Operação concluída com sucesso.');

            if ($failureRedirect) {
                return redirect()->route($failureRedirect)->with('toast_success', $message);
            }

            return back()->with('toast_success', $message);
        } catch (NodeApiException $exception) {
            return back()->with('toast_error', $exception->getMessage());
        } catch (\RuntimeException $exception) {
            return back()->with('toast_error', $exception->getMessage());
        }
    }

    public function autorize($id)
    {
        return $this->runAction($id, 'autorizar', [], 'Reserva autorizada com sucesso!');
    }

    public function decline($id)
    {
        return $this->runAction($id, 'recusar', [], 'Reserva recusada.');
    }

    public function deliver(Request $request, $id)
    {
        return $this->runAction($id, 'entregar', $request->only(['atribuicao', 'atribuicao_kit']));
    }

    public function receive(Request $request, $id)
    {
        return $this->runAction($id, 'receber', $request->only(['return_notes', 'broken_items', 'broken_kits']));
    }

    public function finalize($id)
    {
        return $this->runAction($id, 'finalizar');
    }

    public function pay($id)
    {
        return $this->runAction($id, 'pagar');
    }

    public function cancel($id)
    {
        return $this->runAction(
            $id,
            'cancelar',
            [],
            'Reserva cancelada. As unidades atribuídas voltaram a ficar disponíveis.',
            'reserves.all'
        );
    }
}
