<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class CentroCustoController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser('admin/cost-centers');
            $data = $response['data'] ?? [];
            return view('admin.centros.index', [
                'centros' => $this->objects($data['centros'] ?? []),
                'cost_center_user' => $this->objects($data['cost_center_user'] ?? []),
                'users' => $this->objects($data['users'] ?? []),
            ]);
        }
        return redirect('/');
    }

    public function create()
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser('admin/cost-centers/users');
            return view('admin.centros.create', ['users' => $this->objects($response['data'] ?? [])]);
        }
        return redirect('/');
    }

    public function orientadorCreate()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            $response = app(NodeApiClient::class)->getAsUser('admin/cost-centers/users');
            return view('orientador.create', ['users' => $this->objects($response['data'] ?? [])]);
        }
        return redirect('/');
    }

    public function store(Request $request)
    {
        $request->validate(
            ['name' => 'required'],
            ['name.required' => 'O Centro deve ter um nome']
        );

        try {
            app(NodeApiClient::class)->postAsUser('admin/cost-centers', [
                'name' => $request->name,
                'user_id' => $request->user_id,
            ]);
        } catch (NodeApiException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        if (Auth::user()->user_type_id == 1) {
            return redirect('admin/centros')->with('toast_success', 'Centro criado com sucesso!');
        }
        return redirect('/')->with('toast_success', 'Centro criado com sucesso!');
    }

    public function pagar($id)
    {
        try {
            app(NodeApiClient::class)->putAsUser(
                'admin/cost-centers/' . urlencode((string) $id) . '/pay'
            );
        } catch (NodeApiException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        }
        return redirect('admin/centros')->with('toast_success', 'Dívidas pagas com sucesso!');
    }

    public function destroy($id)
    {
        try {
            app(NodeApiClient::class)->deleteAsUser('admin/cost-centers/' . urlencode((string) $id));
        } catch (NodeApiException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        }
        return redirect('admin/centros')->with('toast_success', 'Centro Eliminado');
    }

    public function reservas($id)
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser(
                'admin/cost-centers/' . urlencode((string) $id) . '/reservations'
            );
            $data = $response['data'] ?? [];

            return view('admin.centros.reservas', [
                'reserves' => collect($data['reserves'] ?? [])->map(function ($reserve) {
                    $reserve = (object) $reserve;
                    $reserve->user = (object) ($reserve->user ?? []);
                    $reserve->reserveState = (object) ($reserve->reserveState ?? []);
                    return $reserve;
                }),
                'id' => $id,
                'topEquipamentos' => collect($data['topEquipamentos'] ?? []),
            ]);
        }
        return redirect('/');
    }

    private function objects(array $rows)
    {
        return collect($rows)->map(function ($row) {
            return (object) $row;
        });
    }
}
