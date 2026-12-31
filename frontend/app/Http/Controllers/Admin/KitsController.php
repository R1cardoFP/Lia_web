<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class KitsController extends Controller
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

    private function kitImageUrl($path)
    {
        $imagePath = ltrim((string) $path, '/');
        if ($imagePath === '') {
            return null;
        }
        return is_file(public_path($imagePath))
            ? asset($imagePath)
            : asset('storage/' . $imagePath);
    }

    private function listing(Request $request, $state, $view, $emptyMessage)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $response = $this->requestNode('GET', 'admin/inventory/kit-unities', [], [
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
            $results = $unidades->map(function ($unidade) {
                return [
                    'id' => $unidade->id,
                    'liaCode' => $unidade->lia_code,
                    'ipvcReference' => $unidade->ipvc_ref,
                    'stateId' => (int) $unidade->kit_unity_state_id,
                    'kit' => [
                        'id' => $unidade->kit->id,
                        'name' => $unidade->kit->name,
                        'description' => $unidade->kit->description,
                        'imageUrl' => $this->kitImageUrl($unidade->kit->image),
                        'priceDay' => $unidade->kit->price_day,
                    ],
                ];
            })->values();

            return response()->json($results);
        }
        return view($view, [
            'unidades' => $unidades,
            'stateId' => (int) $state,
            'emptyMessage' => $emptyMessage,
        ]);
    }

    public function index(Request $request)
    {
        return $this->listing($request, 1, 'admin.kitUnities.index', 'Nenhuma unidade encontrada.');
    }

    public function ocultos(Request $request)
    {
        return $this->listing($request, 2, 'admin.kitunities.ocultos', 'Nenhuma unidade oculta encontrada.');
    }

    public function manutencao(Request $request)
    {
        return $this->listing($request, 4, 'admin.kitUnities.manutencao', 'Nenhuma unidade em manutenção encontrada.');
    }

    public function show($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $data = $this->requestNode('GET', 'admin/inventory/kit-unities/' . (int) $id)['data'] ?? [];
        } catch (NodeApiException $exception) {
            return redirect()->route('kits.index')->with('toast_error', $exception->getMessage());
        }
        if (empty($data['unidade'])) {
            return redirect()->route('kits.index')->with('toast_error', 'Unidade de Kit não encontrada.');
        }
        return view('admin.kitUnities.show', [
            'unidade' => $this->unit($data['unidade']),
            'kit' => $this->object($data['kit'] ?? []),
            'unidadesDoKit' => collect($data['unidadesDoKit'] ?? [])->map(function ($row) {
                return $this->unit($row);
            }),
            'itensLivres' => collect($data['itensLivres'] ?? [])->map(function ($row) {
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
            'ipvc_ref' => 'nullable|string|max:190',
            'kit_unity_state_id' => 'required|integer|in:1,2,3,4',
            'observacoes' => 'nullable|string|max:500',
            'items_kept' => 'required|array|min:1',
            'items_kept.*' => 'required|integer|distinct',
        ]);
        try {
            $response = $this->requestNode('PUT', 'admin/inventory/kit-unities/' . (int) $id, $request->only([
                'lia_code', 'ipvc_ref', 'kit_unity_state_id', 'observacoes', 'items_kept',
            ]));
            if (!empty($response['data']['forced_hidden'])) {
                return back()->with('toast_warning', 'Kit atualizado! A mala foi forçada para Oculto porque contém itens em manutenção/ocultos.');
            }
            return back()->with('toast_success', 'Unidade de kit atualizada com sucesso!');
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
    }

    public function destroy($id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        try {
            $this->requestNode('POST', 'admin/inventory/kit-unities/' . (int) $id . '/annul');
            return redirect()->route('kits.index')->with('toast_success', 'Unidade anulada e stock atualizado com sucesso!');
        } catch (NodeApiException $exception) {
            return back()->with('toast_error', $exception->getMessage());
        }
    }

    public function create()
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        return view('admin.kits.create', [
            'categorias' => app(NodeApiClient::class)->getCategories(),
        ]);
    }

    public function store(Request $request)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'name' => 'required|string|max:190',
            'description' => 'required|string|max:1100',
            'price' => 'required|numeric|min:0',
            'price_day' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'ipvc_ref' => 'nullable|string|max:190',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);
        $image = $request->hasFile('image')
            ? $request->file('image')->storeAs('images/kits', Str::uuid()->toString() . '.' . $request->file('image')->getClientOriginalExtension(), 'public')
            : 'images/empty.png';
        $kitData = $request->only(['name', 'description', 'ipvc_ref', 'price', 'price_day', 'quantity']);
        $kitData['image_path'] = $image;
        $request->session()->put('dados_do_kit', $kitData);
        return redirect()->route('kits.createUnities')->with([
            'kit_nome' => $request->name,
            'quantity' => $request->quantity,
        ]);
    }

    public function createUnities(Request $request)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $kitData = $request->session()->get('dados_do_kit');
        if (!$kitData) {
            return redirect()->route('kits.create')->with('toast_error', 'Por favor, preencha primeiro os dados do kit.');
        }
        try {
            $freeItems = $this->requestNode('GET', 'admin/inventory/item-unities', [], [
                'state_id' => 'available',
            ])['data'] ?? [];
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
        return view('admin.kitUnities.create', [
            'kitName' => $kitData['name'],
            'quantity' => $kitData['quantity'],
            'itensLivres' => collect($freeItems)->map(function ($row) {
                return $this->unit($row);
            }),
        ]);
    }

    public function storeUnities(Request $request)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $kit = $request->session()->get('dados_do_kit');
        if (!$kit) {
            return redirect()->route('kits.create')->with('toast_error', 'Sessão expirada. Recomece o processo.');
        }
        $quantity = (int) $kit['quantity'];
        $rules = [
            'lia_codes' => 'required|array|size:' . $quantity,
            'lia_codes.*' => 'required|string|max:190|distinct',
            'ipvc_ref' => 'nullable|array',
            'ipvc_ref.*' => 'nullable|string|max:190|distinct',
            'items_for_unity' => 'required|array|size:' . $quantity,
        ];
        for ($index = 0; $index < $quantity; $index++) {
            $rules['items_for_unity.' . $index] = 'required|array|min:1';
            $rules['items_for_unity.' . $index . '.*'] = 'required|integer|distinct';
        }
        $request->validate($rules);
        $units = [];
        foreach ($request->lia_codes as $index => $code) {
            $units[] = [
                'lia_code' => $code,
                'ipvc_ref' => $request->input('ipvc_ref.' . $index),
                'items' => array_map('intval', $request->input('items_for_unity.' . $index, [])),
            ];
        }
        $kitData = [
            'name' => $kit['name'],
            'description' => $kit['description'],
            'price' => $kit['price'],
            'price_day' => $kit['price_day'],
            'quantity' => $kit['quantity'],
            'image' => $kit['image_path'],
        ];
        try {
            $response = $this->requestNode('POST', 'admin/inventory/kits', [
                'kit' => $kitData,
                'units' => $units,
            ]);
            $request->session()->forget('dados_do_kit');
            if (!empty($response['data']['has_hidden_units'])) {
                return redirect()->route('kits.index')->with('toast_warning', 'Kit guardado, mas ficará oculto pois contém peças em manutenção/uso.');
            }
            return redirect()->route('kits.index')->with('toast_success', 'Kit e respetivas unidades gravados e disponíveis com sucesso!');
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
            $response = $this->requestNode('GET', 'admin/inventory/kits/' . (int) $id);
            $kit = $this->object($response['data']['kit'] ?? []);
            if (empty($kit->id)) {
                return redirect()->route('kits.index')->with('toast_error', 'Kit não encontrado.');
            }
            return view('admin.kits.edit', [
                'kit' => $kit,
                'categorias' => app(NodeApiClient::class)->getCategories(),
            ]);
        } catch (NodeApiException $exception) {
            return redirect()->route('kits.index')->with('toast_error', $exception->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        if (!$this->allowed()) {
            return redirect('/');
        }
        $request->validate([
            'name' => 'required|string|max:190',
            'description' => 'required|string|max:1100',
            'price' => 'required|numeric|min:0',
            'price_day' => 'required|numeric|min:0',
            'ipvc_ref' => 'nullable|string|max:190',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);
        try {
            $existing = $this->requestNode('GET', 'admin/inventory/kits/' . (int) $id)['data']['kit'] ?? null;
            if (!$existing) {
                return redirect()->route('kits.index')->with('toast_error', 'Kit não encontrado.');
            }
            $kit = $request->only(['name', 'description', 'ipvc_ref', 'price', 'price_day']);
            $kit['image'] = $request->hasFile('image')
                ? $request->file('image')->storeAs('images/kits', Str::uuid()->toString() . '.' . $request->file('image')->getClientOriginalExtension(), 'public')
                : ($existing['image'] ?? 'images/empty.png');
            $this->requestNode('PUT', 'admin/inventory/kits/' . (int) $id, ['kit' => $kit]);
            return redirect()->route('kits.index')->with('toast_success', 'Kit atualizado com sucesso!');
        } catch (NodeApiException $exception) {
            return $this->apiError($exception);
        }
    }
}
