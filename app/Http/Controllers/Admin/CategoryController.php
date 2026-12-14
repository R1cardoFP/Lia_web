<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class CategoryController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser('admin/categories');
            $categories = collect($response['data'] ?? [])->map(function ($row) {
                return (object) $row;
            });
            return view('admin.categories.index', ['categories' => $categories]);
        }
        return redirect('/');
    }

    public function create()
    {
        if (Auth::user()->user_type_id == 1) {
            return view('admin.categories.create');
        }
        return redirect('/');
    }

    public function store(Request $request)
    {
        $request->validate(['description' => 'required']);

        if ($request->image != null) {
            $imagePath = $request->file('image');
            $imageName = time() . '.' . $imagePath->getClientOriginalExtension();
            $path = $imagePath->storeAs('images/categories', $imageName, 'public');
        } else {
            $path = 'images/categories/sc.jpg';
        }

        try {
            app(NodeApiClient::class)->postAsUser('admin/categories', [
                'description' => $request->description,
                'image' => $path,
            ]);
        } catch (NodeApiException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        return redirect()->to('/admin/categories');
    }

    public function edit($id)
    {
        if (Auth::user()->user_type_id == 1) {
            try {
                $response = app(NodeApiClient::class)->getAsUser('admin/categories/' . urlencode((string) $id));
            } catch (NodeApiException $exception) {
                return redirect('/admin/categories')->with('toast_error', $exception->getMessage());
            }
            return view('admin.categories.edit', ['categoria' => (object) $response['data']]);
        }
        return redirect('/');
    }

    public function update(Request $request, $id)
    {
        $request->validate(
            ['description' => 'required'],
            ['description.required' => 'A categoria deve ter um nome']
        );

        try {
            if ($request->image != null) {
                $imagePath = $request->file('image');
                $imageName = time() . '.' . $imagePath->getClientOriginalExtension();
                $path = $imagePath->storeAs('images/categories', $imageName, 'public');
            } else {
                $current = app(NodeApiClient::class)->getAsUser('admin/categories/' . urlencode((string) $id));
                $path = $current['data']['image'];
            }

            app(NodeApiClient::class)->putAsUser('admin/categories/' . urlencode((string) $id), [
                'description' => $request->description,
                'image' => $path,
            ]);
        } catch (NodeApiException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        return redirect()->to('/admin/categories');
    }

    public function destroy($id)
    {
        try {
            app(NodeApiClient::class)->deleteAsUser('admin/categories/' . urlencode((string) $id));
        } catch (NodeApiException $exception) {
            return redirect()->to('/admin/categories')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->to('/admin/categories')->with('toast_error', $exception->getMessage());
        }
        return redirect()->to('/admin/categories')->with('toast_success', 'Categoria Apagada');
    }
}
