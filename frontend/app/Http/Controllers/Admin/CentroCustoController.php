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

    public function edit($id)
    {
        if ((int) Auth::user()->user_type_id !== 1) {
            return redirect('/');
        }

        try {
            $response = app(NodeApiClient::class)->getAsUser('admin/cost-centers');
        } catch (NodeApiException $exception) {
            return redirect()->route('centro.index')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->route('centro.index')->with('toast_error', $exception->getMessage());
        }

        $data = $response['data'] ?? [];
        $centro = collect($data['centros'] ?? [])->first(
            fn ($row) => (int) ($row['id'] ?? 0) === (int) $id
        );
        if (!$centro) {
            return redirect()->route('centro.index')->with('toast_error', 'Centro de custo não encontrado.');
        }

        $authorizedUserIds = collect($data['cost_center_user'] ?? [])
            ->filter(fn ($row) => (int) ($row['cost_center_id'] ?? 0) === (int) $id)
            ->pluck('user_id')
            ->map(fn ($userId) => (int) $userId)
            ->all();

        return view('admin.centros.edit', [
            'centro' => (object) $centro,
            'users' => $this->objects($data['users'] ?? []),
            'authorizedUserIds' => $authorizedUserIds,
        ]);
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

    public function update(Request $request, $id)
    {
        if ((int) Auth::user()->user_type_id !== 1) {
            return redirect('/');
        }

        $rules = ['name' => 'required|string|max:255'];
        if ((int) $id !== 1) {
            $rules['user_ids'] = 'sometimes|array';
            $rules['user_ids.*'] = 'integer|min:1';
        }
        $request->validate($rules);

        $data = ['name' => $request->input('name')];
        if ((int) $id !== 1) {
            $data['user_ids'] = array_values(array_unique(array_map(
                'intval',
                $request->input('user_ids', [])
            )));
        }

        try {
            app(NodeApiClient::class)->putAsUser(
                'admin/cost-centers/' . urlencode((string) $id),
                $data
            );
        } catch (NodeApiException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        return redirect()->route('centro.index')->with('toast_success', 'Centro atualizado com sucesso!');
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
        return redirect('admin/centros')->with('toast_success', 'Centro desativado');
    }

    public function activate($id)
    {
        try {
            app(NodeApiClient::class)->putAsUser('admin/cost-centers/' . urlencode((string) $id) . '/activate');
        } catch (NodeApiException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('admin/centros')->with('toast_error', $exception->getMessage());
        }
        return redirect('admin/centros')->with('toast_success', 'Centro reativado');
    }

    public function reservas($id)
    {
        if (Auth::user()->user_type_id == 1) {
            try {
                $response = app(NodeApiClient::class)->getAsUser(
                    'admin/cost-centers/' . urlencode((string) $id) . '/reservations'
                );
            } catch (NodeApiException $exception) {
                return redirect()->route('centro.index')->with('toast_error', $exception->getMessage());
            } catch (RuntimeException $exception) {
                return redirect()->route('centro.index')->with('toast_error', $exception->getMessage());
            }
            $data = $response['data'] ?? [];

            return view('admin.centros.reservas', [
                'centro' => (object) ($data['centro'] ?? ['id' => $id, 'name' => '', 'active' => 1]),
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
