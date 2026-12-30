<?php

namespace App\Http\Controllers\User;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use App\Services\ReservaUtilizador;
use Illuminate\Http\Request;
use RuntimeException;

class PerfilController extends Controller
{
    public function index()
    {
        return view('user.perfil.index');
    }

    public function reserves()
    {
        return view('user.perfil.reserves', [
            'reservas' => ReservaUtilizador::todas(),
        ]);
    }

    public function reserve($id)
    {
        try {
            $reserva = ReservaUtilizador::uma($id);
        } catch (NodeApiException $exception) {
            // A API também responde 404 quando a reserva é de outra pessoa
            if ($exception->getCode() === 404) {
                abort(404);
            }
            throw $exception;
        }

        return view('user.perfil.reserve', ['reserva' => $reserva]);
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
