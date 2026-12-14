<?php

namespace App\Http\Controllers\User;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use RuntimeException;

class PerfilController extends Controller
{
    public function index()
    {
        return view('user.perfil.index', [
            'userTypes' => $this->fetchUserTypes(),
        ]);
    }

    public function reserves()
    {
        $response = app(NodeApiClient::class)->getAsUser('reservas/historico');
        $rows = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];

        $reserves = collect();
        $reserveKits = collect();
        $kitsById = [];
        $reserveItens = collect();
        $itensById = [];

        foreach ($rows as $row) {
            $state = isset($row['reserve_state']) && is_array($row['reserve_state'])
                ? (object) $row['reserve_state']
                : (object) ['id' => $row['reserve_state_id'] ?? 1, 'description' => 'Pendente'];

            $reserves->push((object) [
                'id' => $row['id'],
                'user_id' => $row['user_id'],
                'description' => $row['description'] ?? '',
                'start_date' => $row['start_date'] ?? null,
                'end_date' => $row['end_date'] ?? null,
                'reserve_state_id' => $row['reserve_state_id'] ?? 1,
                'reserveState' => $state,
            ]);

            if (!empty($row['kit_reserves']) && is_array($row['kit_reserves'])) {
                foreach ($row['kit_reserves'] as $kr) {
                    $reserveKits->push((object) [
                        'id' => $kr['id'] ?? null,
                        'reserve_id' => $kr['reserve_id'],
                        'kit_id' => $kr['kit_id'],
                        'quantity' => $kr['quantity'] ?? 1,
                    ]);
                    if (!empty($kr['kit']) && is_array($kr['kit'])) {
                        $kitsById[$kr['kit']['id']] = (object) $kr['kit'];
                    }
                }
            }

            if (!empty($row['item_reserves']) && is_array($row['item_reserves'])) {
                foreach ($row['item_reserves'] as $ir) {
                    $reserveItens->push((object) [
                        'id' => $ir['id'] ?? null,
                        'reserve_id' => $ir['reserve_id'],
                        'item_id' => $ir['item_id'],
                        'quantity' => $ir['quantity'] ?? 1,
                    ]);
                    if (!empty($ir['item']) && is_array($ir['item'])) {
                        $itensById[$ir['item']['id']] = (object) $ir['item'];
                    }
                }
            }
        }

        return view('user.perfil.reserves', [
            'reserves' => $reserves,
            'reserve_kits' => $reserveKits,
            'kits' => collect(array_values($kitsById)),
            'reserve_itens' => $reserveItens,
            'itens' => collect(array_values($itensById)),
        ]);
    }

    public function edit()
    {
        return view('user.perfil.edit', [
            'userTypes' => $this->fetchUserTypes(),
        ]);
    }

    public function update(Request $request)
    {
        $fields = [
            'name' => $request->input('name', ''),
            'phone' => $request->input('phone', ''),
            'tipo_user' => $request->input('tipo_user', ''),
            'curso' => $request->input('curso', ''),
            'n_aluno' => $request->input('n_aluno', ''),
        ];
        $files = $request->hasFile('image') ? ['image' => $request->file('image')] : [];

        try {
            app(NodeApiClient::class)->postMultipartAsUser('perfil/edit', $fields, $files);
        } catch (NodeApiException $exception) {
            $errors = $exception->getErrors();
            if (!empty($errors)) {
                return redirect()->back()->withErrors($errors)->withInput();
            }
            return redirect()->back()->withErrors(['phone' => $exception->getMessage()])->withInput();
        } catch (RuntimeException $exception) {
            return redirect()->back()->withErrors(['name' => $exception->getMessage()])->withInput();
        }

        return redirect(route('perfil.index'));
    }

    private function fetchUserTypes()
    {
        $response = app(NodeApiClient::class)->getAsUser('perfil/tipos-utilizador');
        $rows = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];

        return collect($rows)->map(function ($row) {
            return (object) $row;
        });
    }
}
