<?php

namespace App\Http\Controllers\User;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class LiaSpaceController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            return view('user.lia_space.index', ['hoje' => $this->hoje()]);
        }
        if ((int) Auth::user()->user_type_id === 5) {
            return redirect()->route('space.meu-posto');
        }
        return redirect('/');
    }

    /**
     * Para todos os tipos: um posto pode ser reservado para quem não é bolseiro.
     */
    public function meuPosto()
    {
        try {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/meu-posto');
        } catch (RuntimeException $exception) {
            report($exception);
            return view('user.lia_space.meu_posto', ['falhou' => true, 'postoAtual' => null, 'historico' => collect()]);
        }

        $data = $response['data'] ?? [];
        $postoAtual = !empty($data['posto_atual']) ? $this->atribuicao($data['posto_atual']) : null;

        return view('user.lia_space.meu_posto', [
            'falhou' => false,
            'postoAtual' => $postoAtual,
            // A API também devolve o posto atual no histórico, e aqui já aparece em cima
            'historico' => collect($data['historico'] ?? [])
                ->map(fn ($row) => $this->atribuicao($row))
                ->reject(fn ($row) => $postoAtual && $row->id === $postoAtual->id)
                ->values(),
        ]);
    }

    /**
     * Junta à atribuição as datas em dd/mm/aaaa e o estado que a página mostra.
     */
    private function atribuicao(array $row)
    {
        $atribuicao = (object) $row;
        $atribuicao->inicio = !empty($row['start_date']) ? Carbon::parse($row['start_date'])->format('d/m/Y') : '—';
        $atribuicao->fim = !empty($row['end_date']) ? Carbon::parse($row['end_date'])->format('d/m/Y') : '—';

        if (!empty($row['ativo'])) {
            $atribuicao->estado = 'Ativo';
        } elseif (!empty($row['start_date']) && substr($row['start_date'], 0, 10) > $this->hoje()) {
            $atribuicao->estado = 'Por começar';
        } else {
            $atribuicao->estado = 'Terminado';
        }

        return $atribuicao;
    }

    /**
     * O dia de hoje em Lisboa. O Laravel e a API trabalham em UTC.
     */
    private function hoje()
    {
        return Carbon::now('Europe/Lisbon')->toDateString();
    }

    public function callendar()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            return view('user.lia_space.callendar', ['hoje' => $this->hoje()]);
        }
        return redirect('/');
    }

    public function getPostos(Request $request)
    {
        $params = array_filter([
            'date' => $request->input('date'),
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/postos', $params);
        } catch (NodeApiException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getCode() ?: 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 500);
        }

        return response()->json(isset($response['data']) ? $response['data'] : []);
    }

    public function getReservas(Request $request)
    {
        $params = [];
        if ($request->filled('id')) {
            $params['id'] = $request->input('id');
        }

        $response = app(NodeApiClient::class)->getAsUser('lia-space/reservas', $params);
        $reservas = isset($response['data']['reservas']) && is_array($response['data']['reservas'])
            ? $response['data']['reservas']
            : [];

        return collect($reservas)->map(function ($reserva) {
            $occupantId = isset($reserva['occupant_id']) ? $reserva['occupant_id'] : 0;
            $color = $this->generateColorFromId($occupantId);
            $spaceCode = isset($reserva['space_code']) ? $reserva['space_code'] : '';

            return [
                'id' => $reserva['id'],
                'space_code' => $spaceCode,
                'title' => !empty($reserva['description']) ? $reserva['description'] : "Posto {$spaceCode}",
                'start' => $reserva['start_date'],
                'end' => $reserva['end_date'],
                'bolseiro' => isset($reserva['occupant_name']) ? $reserva['occupant_name'] : 'Desconhecido',
                'email' => isset($reserva['occupant_email']) ? $reserva['occupant_email'] : '',
                'backgroundColor' => $color,
                'borderColor' => $color,
                'users' => isset($reserva['users']) ? $reserva['users'] : [],
            ];
        });
    }

    public function getBolseiro(Request $request, $postoID = null)
    {
        $code = $postoID ?: ($request->input('postoID') ?: $request->input('spaceID'));
        $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $code));
        $bolseiros = isset($response['data']['bolseiros']) ? $response['data']['bolseiros'] : [];

        return response()->json(['bolseiro' => $bolseiros]);
    }

    public function reservas()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/reservas');
            $data = isset($response['data']) ? $response['data'] : [];
            $reservas = collect(isset($data['reservas']) ? $data['reservas'] : [])->map(function ($row) {
                return (object) $row;
            });
            $users = collect(isset($data['users']) ? $data['users'] : [])->map(function ($row) {
                return (object) $row;
            });

            return view('admin.lia_space.reservas', [
                'reservas' => $reservas,
                'users' => $users,
            ]);
        }
        return redirect('/');
    }

    public function getSpace(Request $request)
    {
        if (!$request->filled('spaceID')) {
            return response()->json(['space' => null]);
        }

        $response = app(NodeApiClient::class)->getAsUser(
            'lia-space/detalhe/' . urlencode((string) $request->input('spaceID'))
        );
        $data = isset($response['data']) ? $response['data'] : [];
        if (empty($data['space'])) {
            return response()->json(['space' => null]);
        }

        $reservasFormatted = collect(isset($data['reservas']) ? $data['reservas'] : [])->map(function ($r) {
            return [
                'start_date' => Carbon::parse($r['start_date'])->format('d/m/Y'),
                'end_date' => Carbon::parse($r['end_date'])->format('d/m/Y'),
            ];
        })->values()->all();

        return response()->json([
            'space' => $data['space'],
            'itens' => isset($data['itens']) ? $data['itens'] : [],
            'reservas' => $reservasFormatted,
        ]);
    }

    public function checkAvailability(Request $request)
    {
        try {
            $response = app(NodeApiClient::class)->postAsUser('lia-space/disponibilidade', [
                'spaceID' => $request->input('spaceID'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
            ]);
        } catch (NodeApiException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getCode() ?: 400);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 500);
        }

        return response()->json(['available' => !empty($response['available'])]);
    }

    public function reserve(Request $request)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            $codigo = $request->input('spaceID');
            $data = [];
            $falhou = false;
            if (is_string($codigo) && ctype_digit($codigo)) {
                try {
                    $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . $codigo);
                    $data = $response['data'] ?? [];
                } catch (RuntimeException $exception) {
                    report($exception);
                    $falhou = true;
                }
            }

            // Datas que vêm da sala. Se faltarem ou já tiverem passado, começa hoje
            $hoje = $this->hoje();
            $inicio = $this->dataValida($request->input('start_date'), $hoje) ?? $hoje;
            $fim = $this->dataValida($request->input('end_date'), $inicio) ?? $inicio;

            return view('user.lia_space.reserve', [
                'falhou' => $falhou,
                'hoje' => $hoje,
                'space' => !empty($data['space']) ? (object) $data['space'] : null,
                'itens' => $data['itens'] ?? [],
                'costCenters' => collect(isset($data['costCenters']) ? $data['costCenters'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'users' => collect(isset($data['bolseiroUsers']) ? $data['bolseiroUsers'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'start_date' => $inicio,
                'end_date' => $fim,
            ]);
        }
        return redirect('/');
    }

    /**
     * Devolve a data se for aaaa-mm-dd e não for anterior a $minimo. Senão, null.
     */
    private function dataValida($data, $minimo)
    {
        $valida = is_string($data) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $p) && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);

        return $valida && $data >= $minimo ? $data : null;
    }

    // O Request vem primeiro: com o $id antes, o PHP 8 com Laravel 6 dá erro ao chamar o método
    public function createReserve(Request $request, $id)
    {
        $request->validate([
            'description' => 'required|string|max:191',
            'start_date' => 'bail|required|date_format:Y-m-d|after_or_equal:' . $this->hoje(),
            'end_date' => 'bail|required|date_format:Y-m-d|after_or_equal:start_date',
            'cost_center_id' => 'required|integer',
            // Um ou o outro. Se vierem os dois, a API usa o email
            'occupant_id' => 'nullable|integer|required_without:occupant_email',
            'occupant_email' => 'nullable|string|email:filter|max:191',
        ], [
            'description.required' => 'Escreve o motivo da reserva.',
            'description.max' => 'O motivo não pode ter mais de 191 caracteres.',
            'start_date.required' => 'Escolhe a data de início.',
            'start_date.date_format' => 'A data de início não é válida.',
            'start_date.after_or_equal' => 'A data de início não pode ser anterior a hoje.',
            'end_date.required' => 'Escolhe a data de fim.',
            'end_date.date_format' => 'A data de fim não é válida.',
            'end_date.after_or_equal' => 'A data de fim não pode ser anterior à data de início.',
            'cost_center_id.required' => 'Escolhe o centro de custos.',
            'occupant_id.required_without' => 'Escolhe um utilizador da lista ou escreve um email.',
            'occupant_email.email' => 'Escreve um email válido.',
            'occupant_email.max' => 'O email não pode ter mais de 191 caracteres.',
        ]);

        try {
            app(NodeApiClient::class)->postAsUser('lia-space/reservar/' . (int) $id, [
                'description' => $request->input('description'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'cost_center_id' => $request->input('cost_center_id'),
                'occupant_id' => $request->input('occupant_id'),
                'occupant_email' => $request->input('occupant_email'),
                'origin' => 'user',
            ]);
        } catch (RuntimeException $exception) {
            $recusada = $exception instanceof NodeApiException && $exception->getCode() >= 400 && $exception->getCode() < 500;
            if (!$recusada) {
                // Sem resposta não se sabe se a reserva ficou feita
                report($exception);
                return back()->withInput()->withErrors(['reserva' => 'Não foi possível confirmar a reserva. Antes de tentares outra vez, vê no calendário se ficou feita.']);
            }
            return back()->withInput()->withErrors($exception->getErrors() ?: ['reserva' => $exception->getMessage()]);
        }

        return redirect('/lia-space')->with('success', 'Reserva realizada!');
    }

    public function edit($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $id));
            $data = isset($response['data']) ? $response['data'] : [];
            if (empty($data['space'])) {
                return response()->json(['space' => null]);
            }

            return view('user.lia_space.edit', [
                'space' => (object) $data['space'],
                'itens' => collect(isset($data['itens']) ? $data['itens'] : [])->map(function ($row) {
                    return (object) $row;
                }),
            ]);
        }
        return redirect('/');
    }

    private function generateColorFromId($id)
    {
        $hash = md5((string) $id);
        $color = '#' . substr($hash, 0, 6);
        while ($this->isColorTooLight($color)) {
            $hash = md5($hash);
            $color = '#' . substr($hash, 0, 6);
        }
        return $color;
    }

    private function isColorTooLight($color)
    {
        $r = hexdec(substr($color, 1, 2));
        $g = hexdec(substr($color, 3, 2));
        $b = hexdec(substr($color, 5, 2));
        $luminosity = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminosity > 0.7;
    }
}
