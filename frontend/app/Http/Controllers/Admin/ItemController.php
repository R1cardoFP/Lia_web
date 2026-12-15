<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ItemController extends Controller
{
    private function allowed()
    {
        return Auth::check() && in_array((int) Auth::user()->user_type_id, [1, 2], true);
    }

    private function requestNode($method, $path, array $data = [], array $query = [])
    {
        $client = app(NodeApiClient::class);
        if ($method === 'GET') {
            return $client->getAsUser($path, $query);
        }
        if ($method === 'POST') {
            return $client->postAsUser($path, $data);
        }
        return $client->putAsUser($path, $data);
    }

    private function object($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_values($value) === $value) {
            return collect($value)->map(function ($row) {
                return $this->object($row);
            });
        }
        $object = new \stdClass();
        foreach ($value as $key => $entry) {
            $object->{$key} = $this->object($entry);
        }
        return $object;
    }

    private function unit($value)
    {
        $attributes = $this->object($value);
        return new class($attributes) {
            public function __construct($attributes)
            {
                foreach ($attributes as $key => $value) {
                    $this->{$key} = $value;
                }
                if (!empty($this->data_aquisicao)) {
                    $this->data_aquisicao = Carbon::parse($this->data_aquisicao);
                    $this->tempo_de_vida = $this->data_aquisicao->locale('pt')->diffForHumans([
                        'parts' => 2,
                        'syntax' => Carbon::DIFF_RELATIVE_TO_NOW,
                    ]);
                } else {
                    $this->tempo_de_vida = 'Desconhecido';
                }
            }

            public function reservaAtiva()
            {
                return $this->active_reservation_id ?? null;
            }
        };
    }

    private function apiError(NodeApiException $exception)
    {
        $errors = $exception->getErrors();
        return back()->withInput()->withErrors(
            $errors ?: ['inventory' => $exception->getMessage()]
        );
    }

    private function listing(Request $request, $state, $view, $emptyMessage)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }

        try {
            $response = $this->requestNode('GET', 'admin/inventory/item-unities', [], [
                'state_id' => $state,
                'search' => $request->get('search', ''),
                'sort' => $request->get('sort', 'nome'),
            ]);
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
        $unidades = collect($response['data'] ?? [])->map(function ($row) {
            return $this->unit($row);
        });

        if ($request->ajax()) {
            $output = '';
            foreach ($unidades as $unidade) {
                if (!$unidade->item) {
                    continue;
                }
                $output .= '<div class="col-sm-3 mb-4"><div class="card h-100"><div class="card-body d-flex flex-column justify-content-center text-center">'
                    . '<h1 class="card-title">' . e($unidade->item->nome) . '</h1>'
                    . '<small class="text-muted mb-2">Ref: ' . e($unidade->ipvc_ref) . '</small>'
                    . '<p class="text-muted mb-2">LIA: ' . e($unidade->lia_code) . '</p>'
                    . '<p class="card-text card-text-preco">' . number_format((float) ($unidade->item->price_day ?? 0), 2, ',', '.') . ' € / dia</p>'
                    . '<a class="btn btn-primary mx-auto" style="width: 140px;" href="' . route('itens.show', ['id' => $unidade->id]) . '">VER DETALHES</a>'
                    . '</div></div></div>';
            }
            if ($unidades->isEmpty()) {
                $output = '<div class="col-12"><p class="text-muted text-center">' . e($emptyMessage) . '</p></div>';
            }
            return response()->json($output);
        }

        return view($view, ['unidades' => $unidades]);
    }

    public function index(Request $request)
    {
        return $this->listing($request, 1, 'admin.itemUnities.index', 'Nenhuma unidade encontrada.');
    }

    public function ocultos(Request $request)
    {
        return $this->listing($request, 2, 'admin.itemUnities.ocultos', 'Nenhuma unidade oculta encontrada.');
    }

    public function manutencao(Request $request)
    {
        return $this->listing($request, 4, 'admin.itemUnities.manutencao', 'Nenhuma unidade em manutenção encontrada.');
    }

    public function show($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $data = $this->requestNode('GET', 'admin/inventory/item-unities/' . (int) $id)['data'] ?? [];
        } catch (NodeApiException $exception) {
            return redirect()->route('itens.index')->with('toast_error', $exception->getMessage());
        }
        if (empty($data['unidade'])) {
            return redirect()->route('itens.index')->with('toast_error', 'Unidade não encontrada.');
        }
        return view('admin.itemUnities.show', [
            'unidade' => $this->unit($data['unidade']),
            'item' => $this->object($data['item'] ?? []),
            'unidadesDoItem' => collect($data['unidadesDoItem'] ?? [])->map(function ($row) {
                return $this->unit($row);
            }),
        ]);
    }

    public function updateUnity(Request $request, $id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'lia_code' => 'required|string|max:190',
            'item_unity_state_id' => 'required|integer|in:1,2,3,4',
            'data_aquisicao' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'ipvc_ref' => 'nullable|string|max:190',
            'serial_number' => 'nullable|string|max:190',
            'observacoes' => 'nullable|string|max:500',
        ]);
        try {
            $this->requestNode('PUT', 'admin/inventory/item-unities/' . (int) $id, $request->only([
                'lia_code', 'item_unity_state_id', 'data_aquisicao', 'ipvc_ref', 'serial_number', 'observacoes',
            ]));
            return redirect()->route('itens.show', $id)->with('toast_success', 'Unidade individual atualizada com sucesso!');
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
    }

    public function anularUnity($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $this->requestNode('POST', 'admin/inventory/item-unities/' . (int) $id . '/annul');
            return redirect()->route('itens.index')->with('toast_success', 'Unidade anulada e stock atualizado com sucesso!');
        } catch (NodeApiException $exception) {
            return back()->with('toast_error', $exception->getMessage());
        }
    }

    public function create()
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        return view('admin.itens.create', [
            'categorias' => app(NodeApiClient::class)->getCategories(),
        ]);
    }

    public function store(Request $request)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'nome' => 'required|string|max:190',
            'model' => 'required|string|max:190',
            'preco' => 'required|numeric|min:0',
            'price_day' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'categoria_id' => 'required|integer',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);
        $path = $request->hasFile('image')
            ? $request->file('image')->storeAs('images/itens', Str::uuid()->toString() . '.' . $request->file('image')->getClientOriginalExtension(), 'public')
            : 'images/empty.png';
        $itemData = $request->only([
            'nome', 'model', 'observation', 'acessorio', 'preco', 'categoria_id', 'price_day', 'quantity',
        ]);
        $itemData['image'] = $path;
        return redirect()->route('itens.createUnities')->with([
            'item_data' => $itemData,
            'item_nome' => $request->nome,
            'quantity' => $request->quantity,
        ]);
    }

    public function createUnities()
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $itemData = session('item_data');
        $itemName = session('item_nome');
        $quantity = session('quantity');
        if (!$itemData || !$quantity || !$itemName) {
            return redirect()->route('itens.create')->with('toast_error', 'Por favor, preencha os dados do item primeiro.');
        }
        session()->flash('item_data', $itemData);
        session()->flash('item_nome', $itemName);
        session()->flash('quantity', $quantity);
        return view('admin.itemUnities.create', ['item_nome' => $itemName, 'quantity' => $quantity]);
    }

    public function storeUnities(Request $request)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->session()->keep(['item_data', 'item_nome', 'quantity']);
        $request->validate([
            'lia_codes' => 'required|array|min:1',
            'lia_codes.*' => 'required|string|max:190|distinct',
            'ipvc_ref' => 'nullable|array',
            'ipvc_ref.*' => 'nullable|string|max:190|distinct',
            'serial_number' => 'nullable|array',
            'serial_number.*' => 'nullable|string|max:190|distinct',
            'data_aquisicao' => 'nullable|array',
            'data_aquisicao.*' => 'nullable|date_format:Y-m-d|before_or_equal:today',
        ], [
            'lia_codes.*.distinct' => 'Cada código LIA tem de ser diferente.',
            'ipvc_ref.*.distinct' => 'Cada referência IPVC tem de ser diferente.',
            'serial_number.*.distinct' => 'Cada número de série tem de ser diferente.',
        ]);
        $item = session('item_data');
        if (!$item) {
            return redirect()->route('itens.create')->with('toast_error', 'Sessão expirada. Volte a preencher os dados do item.');
        }
        $units = [];
        foreach ($request->lia_codes as $index => $code) {
            $units[] = [
                'lia_code' => $code,
                'ipvc_ref' => $request->input('ipvc_ref.' . $index),
                'serial_number' => $request->input('serial_number.' . $index),
                'data_aquisicao' => $request->input('data_aquisicao.' . $index),
            ];
        }
        try {
            $this->requestNode('POST', 'admin/inventory/items', ['item' => $item, 'units' => $units]);
            session()->forget(['item_data', 'item_nome', 'quantity']);
            return redirect('admin/item-unities')->with('toast_success', 'Item criado com sucesso!');
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
    }

    public function edit($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $response = $this->requestNode('GET', 'admin/inventory/items/' . (int) $id);
            $item = $this->object($response['data']['item'] ?? []);
            if (empty($item->id)) {
                return redirect()->route('itens.index')->with('toast_error', 'Item não encontrado.');
            }
            return view('admin.itens.edit', [
                'item' => $item,
                'categorias' => app(NodeApiClient::class)->getCategories(),
            ]);
        } catch (NodeApiException $exception) {
            return redirect()->route('itens.index')->with('toast_error', $exception->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'nome' => 'required|string|max:190',
            'model' => 'required|string|max:190',
            'preco' => 'required|numeric|min:0',
            'price_day' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'categoria_id' => 'required|integer',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);
        try {
            $detail = $this->requestNode('GET', 'admin/inventory/items/' . (int) $id)['data'] ?? [];
        } catch (NodeApiException $exception) {
            return redirect()->route('itens.index')->with('toast_error', $exception->getMessage());
        }
        if (empty($detail['item'])) {
            return redirect()->route('itens.index')->with('toast_error', 'Item não encontrado.');
        }
        $item = $request->only([
            'nome', 'model', 'preco', 'price_day', 'quantity', 'categoria_id', 'observation', 'acessorio',
        ]);
        $item['image'] = $request->hasFile('image')
            ? $request->file('image')->storeAs('images/itens', Str::uuid()->toString() . '.' . $request->file('image')->getClientOriginalExtension(), 'public')
            : ($detail['item']['image'] ?? 'images/empty.png');
        session(['dados_item_edicao' => $item]);
        return redirect()->route('itens.createUnitiesEtapa', $id);
    }

    public function showUnitiesEtapa($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $data = $this->requestNode('GET', 'admin/inventory/items/' . (int) $id)['data'] ?? [];
        } catch (NodeApiException $exception) {
            return redirect()->route('itens.edit', $id)->with('toast_error', $exception->getMessage());
        }
        $dadosItem = session('dados_item_edicao');
        if (empty($data['item']) || !$dadosItem) {
            return redirect()->route('itens.edit', $id)->with('toast_error', 'Sessão expirada ou item inválido.');
        }
        $units = collect($data['units'] ?? [])->filter(function ($unit) {
            return in_array((int) $unit['item_unity_state_id'], [1, 2, 4], true);
        })->map(function ($unit) {
            return $this->unit($unit);
        })->values();
        return view('admin.itemUnities.edit', [
            'item' => $this->object($data['item']),
            'unidadesAtuais' => $units,
            'novasUnidadesQtd' => (int) $dadosItem['quantity'] - $units->count(),
        ]);
    }

    public function updateUnitiesEtapa(Request $request, $id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'lias_atuais' => 'required|array',
            'lias_atuais.*' => 'required|string|max:190|distinct',
            'data_aquisicao_atuais' => 'nullable|array',
            'data_aquisicao_atuais.*' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'ipvc_ref_atuais' => 'nullable|array',
            'ipvc_ref_atuais.*' => 'nullable|string|max:190|distinct',
            'serial_number_atuais' => 'nullable|array',
            'serial_number_atuais.*' => 'nullable|string|max:190|distinct',
            'novos_lias' => 'nullable|array',
            'novos_lias.*' => 'required|string|max:190|distinct',
            'data_aquisicao_novas' => 'nullable|array',
            'data_aquisicao_novas.*' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'ipvc_ref_novas' => 'nullable|array',
            'ipvc_ref_novas.*' => 'nullable|string|max:190|distinct',
            'serial_number_novas' => 'nullable|array',
            'serial_number_novas.*' => 'nullable|string|max:190|distinct',
        ]);
        $item = session('dados_item_edicao');
        if (!$item) {
            return redirect()->route('itens.edit', $id)->with('toast_error', 'Sessão expirada. Por favor tente novamente.');
        }
        $currentUnits = [];
        foreach ($request->lias_atuais as $unitId => $code) {
            $currentUnits[] = [
                'id' => (int) $unitId,
                'lia_code' => $code,
                'ipvc_ref' => $request->input('ipvc_ref_atuais.' . $unitId),
                'serial_number' => $request->input('serial_number_atuais.' . $unitId),
                'data_aquisicao' => $request->input('data_aquisicao_atuais.' . $unitId),
            ];
        }
        $newUnits = [];
        foreach ($request->input('novos_lias', []) as $index => $code) {
            $newUnits[] = [
                'lia_code' => $code,
                'ipvc_ref' => $request->input('ipvc_ref_novas.' . $index),
                'serial_number' => $request->input('serial_number_novas.' . $index),
                'data_aquisicao' => $request->input('data_aquisicao_novas.' . $index),
            ];
        }
        try {
            $this->requestNode('PUT', 'admin/inventory/items/' . (int) $id, [
                'item' => $item,
                'current_units' => $currentUnits,
                'new_units' => $newUnits,
            ]);
            session()->forget('dados_item_edicao');
            return redirect()->route('itens.index')->with('toast_success', 'Item e unidades gravados com sucesso!');
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
    }
}
