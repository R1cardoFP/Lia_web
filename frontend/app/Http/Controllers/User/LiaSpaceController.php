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
            return view('user.lia_space.index');
        }
        if ((int) Auth::user()->user_type_id === 5) {
            return redirect()->route('space.meu-posto');
        }
        return redirect('/');
    }

    public function meuPosto()
    {
        if (!in_array((int) Auth::user()->user_type_id, [1, 2, 3, 5], true)) {
            return redirect('/');
        }

        try {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/meu-posto');
        } catch (NodeApiException $exception) {
            return redirect('/')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('/')->with('toast_error', $exception->getMessage());
        }

        $data = $response['data'] ?? [];
        return view('user.lia_space.meu_posto', [
            'postoAtual' => !empty($data['posto_atual']) ? (object) $data['posto_atual'] : null,
            'historico' => collect($data['historico'] ?? [])->map(fn ($row) => (object) $row),
        ]);
    }

    public function callendar()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 3) {
            return view('user.lia_space.callendar');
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
            $response = app(NodeApiClient::class)->getAsUser(
                'lia-space/detalhe/' . urlencode((string) $request->input('spaceID'))
            );
            $data = isset($response['data']) ? $response['data'] : [];

            return view('user.lia_space.reserve', [
                'space' => !empty($data['space']) ? (object) $data['space'] : null,
                'costCenters' => collect(isset($data['costCenters']) ? $data['costCenters'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'users' => collect(isset($data['bolseiroUsers']) ? $data['bolseiroUsers'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
            ]);
        }
        return redirect('/');
    }

    public function createReserve($id, Request $request)
    {
        $request->validate([
            'description' => 'required',
        ]);

        if ($request->exists('occupant_email')) {
            $request->validate(['occupant_email' => 'required']);
        }

        try {
            app(NodeApiClient::class)->postAsUser('lia-space/reservar/' . (int) $id, [
                'description' => $request->input('description'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'cost_center_id' => $request->input('cost_center_id'),
                'occupant_id' => $request->input('occupant_id'),
                'occupant_email' => $request->exists('occupant_email') ? $request->input('occupant_email') : null,
                'origin' => 'user',
            ]);
        } catch (RuntimeException $exception) {
            return redirect('/lia-space')->with('toast_error', $exception->getMessage());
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
