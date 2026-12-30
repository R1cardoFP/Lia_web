<?php

namespace App\Http\Controllers\User;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use App\Services\PerfilReserva;
use App\Services\ReservaUtilizador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class PerfilController extends Controller
{
    public function index()
    {
        try {
            $contagens = ReservaUtilizador::contagens();
        } catch (Throwable $error) {
            // Os números são um extra: sem eles o perfil abre na mesma
            Log::warning('Perfil sem os números das reservas: ' . $error->getMessage());
            $contagens = null;
        }

        return view('user.perfil.index', ['contagens' => $contagens]);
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
        return view('user.perfil.edit');
    }

    public function update(Request $request)
    {
        // Sem o tipo, a API guardava sem validar o nome, o curso e o número
        if (!PerfilReserva::tipoValido($request->input('tipo_user'))) {
            return redirect()->back()->withErrors(['tipo_user' => 'Escolhe o tipo de utilizador.'])->withInput();
        }

        // O Laravel troca os campos vazios por null e o null não é enviado: a API mantinha o valor antigo
        $fields = [
            'name' => $request->input('name') ?? '',
            'phone' => $request->input('phone') ?? '',
            'tipo_user' => $request->input('tipo_user'),
            'curso' => $request->input('curso') ?? '',
            'n_aluno' => $request->input('n_aluno') ?? '',
        ];
        $files = $request->hasFile('image') ? ['image' => $request->file('image')] : [];

        try {
            app(NodeApiClient::class)->postMultipartAsUser('perfil/edit', $fields, $files);
        } catch (NodeApiException $exception) {
            $errors = $exception->getErrors();
            if ($exception->getCode() === 413) {
                // A API responde em inglês
                $errors = ['image' => 'A fotografia não pode ter mais de 5 MB.'];
            }
            if (!empty($errors)) {
                return redirect()->back()->withErrors($errors)->withInput();
            }
            return redirect()->back()->withErrors(['phone' => $exception->getMessage()])->withInput();
        } catch (RuntimeException $exception) {
            return redirect()->back()->withErrors(['name' => $exception->getMessage()])->withInput();
        }

        return redirect(route('perfil.index'));
    }
}
