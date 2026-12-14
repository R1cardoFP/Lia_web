<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class LiaSpaceController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            return view('admin.lia_space.index');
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

        return response()->json([
            'space' => $data['space'],
            'itens' => isset($data['itens']) ? $data['itens'] : [],
        ]);
    }

    public function reserve($id)
    {
        if (Auth::user()->user_type_id != 1 && Auth::user()->user_type_id != 2) {
            return redirect('/');
        }

        $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $id));
        $data = isset($response['data']) ? $response['data'] : [];
        if (empty($data['space'])) {
            return response()->json(['error' => 'Espaço não encontrado.'], 404);
        }

        $viewData = [
            'space' => (object) $data['space'],
            'costCenters' => collect(isset($data['costCenters']) ? $data['costCenters'] : [])->map(function ($row) {
                return (object) $row;
            }),
            'users' => collect(isset($data['bolseiroUsers']) ? $data['bolseiroUsers'] : [])->map(function ($row) {
                return (object) $row;
            }),
            'start_date' => null,
            'end_date' => null,
            'description' => null,
        ];

        if (!empty($data['bolseiros'])) {
            $viewData['currentReservation'] = $data['bolseiros'][0];
        }

        return view('admin.lia_space.reserve', $viewData);
    }

    public function createReserve(Request $request, $id)
    {
        $request->validate([
            'description' => 'required',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'cost_center_id' => 'required',
            'occupant_id' => 'nullable',
            'occupant_email' => 'nullable|email',
        ]);

        try {
            app(NodeApiClient::class)->postAsUser('lia-space/reservar/' . (int) $id, [
                'description' => $request->input('description'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'cost_center_id' => $request->input('cost_center_id'),
                'occupant_id' => $request->input('occupant_id'),
                'occupant_email' => $request->input('occupant_email'),
                'origin' => 'admin',
            ]);
        } catch (NodeApiException $exception) {
            return redirect('/admin/lia-space')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('/admin/lia-space')->with('toast_error', $exception->getMessage());
        }

        return redirect('/admin/lia-space')->with('success', 'Reserva realizada!');
    }

    public function editBolseiro($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $id));
            $data = isset($response['data']) ? $response['data'] : [];
            if (empty($data['activeReserve'])) {
                return response()->json(['space' => null]);
            }

            return view('admin.lia_space.load', [
                'space' => (object) $data['activeReserve'],
                'costCenters' => collect(isset($data['costCenters']) ? $data['costCenters'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'users' => collect(isset($data['bolseiroUsers']) ? $data['bolseiroUsers'] : [])->map(function ($row) {
                    return (object) $row;
                }),
            ]);
        }
        return redirect('/');
    }

    public function load(Request $request, $id)
    {
        $request->validate(
            [
                'description' => 'required',
                'start_date' => 'required',
                'end_date' => 'required|after_or_equal:start_date',
                'occupant_id' => 'required',
            ],
            [
                'description.required' => 'A reserva deve ter uma descrição',
                'start_date.required' => 'Insira a data de início',
                'end_date.after_or_equal' => 'A data de término deve ser igual ou posterior à data de início',
                'occupant_id.required' => 'Escolha um email',
            ]
        );

        try {
            app(NodeApiClient::class)->putAsUser('lia-space/reserva/' . urlencode((string) $id), [
                'description' => $request->input('description'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'occupant_id' => $request->input('occupant_id'),
            ]);
        } catch (RuntimeException $exception) {
            return redirect('/admin/lia-space')->with('toast_error', $exception->getMessage());
        }

        return redirect('/admin/lia-space')->with('toast_success', 'Reserva Atualizada!');
    }

    public function searchItens(Request $request)
    {
        if (!$request->ajax()) {
            return null;
        }

        $response = app(NodeApiClient::class)->getAsUser('lia-space/pesquisa-equipamentos', [
            'search' => $request->input('search', ''),
        ]);
        $results = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];

        if (empty($results)) {
            return response()->json('<p>Nenhum item encontrado.</p>');
        }

        $output = '';
        foreach ($results as $entry) {
            $liaCode = isset($entry['lia_code']) ? $entry['lia_code'] : '';
            $liaCodeHtml = $liaCode !== ''
                ? '<span style="color:gray; font-size:0.8em; display:block;">' . htmlspecialchars($liaCode, ENT_QUOTES, 'UTF-8') . '</span>'
                : '';
            $label = (isset($entry['type']) && $entry['type'] === 'kit') ? 'Kit: ' : 'Item: ';
            $name = isset($entry['name']) ? $entry['name'] : '';

            $output .= '<div class="dropdown-item" data-id="' . (int) $entry['id'] . '" data-lia_code="' . htmlspecialchars($liaCode, ENT_QUOTES, 'UTF-8') . '">'
                . '<strong>' . $label . '</strong>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8')
                . ' | ' . $liaCodeHtml
                . '</div>';
        }

        return response()->json($output);
    }

    public function getBolseiro(Request $request, $postoID = null)
    {
        $code = $postoID ?: ($request->input('postoID') ?: $request->input('spaceID'));
        $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $code));
        $data = isset($response['data']) ? $response['data'] : [];
        if (empty($data['space'])) {
            return response()->json(['error' => 'Espaço não encontrado.'], 404);
        }

        $bolseiros = collect(isset($data['bolseiros']) ? $data['bolseiros'] : [])->map(function ($row) {
            return (object) $row;
        })->all();

        return response()->json(['bolseiro' => $bolseiros]);
    }

    public function edit($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            $response = app(NodeApiClient::class)->getAsUser('lia-space/detalhe/' . urlencode((string) $id));
            $data = isset($response['data']) ? $response['data'] : [];
            if (empty($data['space'])) {
                return response()->json(['space' => null]);
            }

            return view('admin.lia_space.edit', [
                'space' => (object) $data['space'],
                'itens' => collect(isset($data['itens']) ? $data['itens'] : [])->map(function ($row) {
                    return (object) $row;
                }),
                'users' => collect(isset($data['allUsers']) ? $data['allUsers'] : [])->map(function ($row) {
                    return (object) $row;
                }),
            ]);
        }
        return redirect('/');
    }

    public function create($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            return view('admin.lia_space.create', ['id' => $id]);
        }
        return redirect('/');
    }

    public function store(Request $request, $id)
    {
        $request->validate(
            [
                'description' => 'required',
                'pc' => 'required',
                'teclado' => 'required',
                'rato' => 'required',
                'lia_code' => 'required',
                'price' => 'required',
                'itens.*' => 'required',
                'lia_codes.*' => 'required',
            ],
            [
                'description.required' => 'O espaço deve ter uma descrição',
                'pc.required' => 'Insira o computador do espaço',
                'teclado.required' => 'Insira o teclado do espaço',
                'rato.required' => 'Insira o rato do espaço',
                'lia_code.required' => 'Insira um código do Lia para este espaço',
                'price.required' => 'O espaço deve ter um preço associado',
                'itens.*.required' => 'Tentou adicionar itens sem descrição',
                'lia_codes.*.required' => 'Tentou adicionar itens sem referência',
            ]
        );

        try {
            app(NodeApiClient::class)->postAsUser('lia-space/posto/' . urlencode((string) $id), [
                'description' => $request->input('description'),
                'pc' => $request->input('pc'),
                'teclado' => $request->input('teclado'),
                'rato' => $request->input('rato'),
                'lia_code' => $request->input('lia_code'),
                'cost' => $request->input('price'),
                'itens' => $request->input('itens', []),
                'lia_codes' => $request->input('lia_codes', []),
            ]);
        } catch (RuntimeException $exception) {
            return redirect('/admin/lia-space/create/' . $id)->with('toast_error', $exception->getMessage());
        }

        return redirect('/admin/lia-space')->with('toast_success', 'Novo espaço criado');
    }

    public function update(Request $request, $id)
    {
        $request->validate(
            [
                'description' => 'required',
                'pc' => 'required',
                'teclado' => 'required',
                'rato' => 'required',
                'lia_code' => 'required',
                'cost' => 'required',
                'itens.*' => 'required',
                'kits.*' => 'required',
                'lia_codes.*' => 'required',
            ],
            [
                'description.required' => 'O espaço deve ter uma descrição',
                'pc.required' => 'Insira o computador do espaço',
                'teclado.required' => 'Insira o teclado do espaço',
                'rato.required' => 'Insira o rato do espaço',
                'lia_code.required' => 'Insira um código do Lia para este espaço',
                'cost.required' => 'O espaço deve ter um preço associado',
                'itens.*.required' => 'Tentou adicionar itens sem descrição',
                'kits.*.required' => 'Tentou adicionar kits sem descrição',
                'lia_codes.*.required' => 'Tentou adicionar itens sem referência',
            ]
        );

        try {
            app(NodeApiClient::class)->putAsUser('lia-space/posto/' . urlencode((string) $id), [
                'description' => $request->input('description'),
                'pc' => $request->input('pc'),
                'teclado' => $request->input('teclado'),
                'rato' => $request->input('rato'),
                'lia_code' => $request->input('lia_code'),
                'cost' => $request->input('cost'),
                'itens' => $request->input('itens', []),
                'kits' => $request->input('kits', []),
                'lia_codes' => $request->input('lia_codes', []),
            ]);
        } catch (RuntimeException $exception) {
            return redirect('/admin/lia-space/' . $id . '/edit')->with('toast_error', $exception->getMessage());
        }

        return redirect('/admin/lia-space')->with('toast_success', 'Espaço Atualizado!');
    }

    public function delete($id)
    {
        app(NodeApiClient::class)->deleteAsUser('lia-space/posto/' . urlencode((string) $id));
    }
}
