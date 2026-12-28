<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
        if ((int) Auth::user()->user_type_id !== 1) {
            return redirect('/');
        }

        $request->validate([
            'description' => 'required',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'description.required' => 'A categoria deve ter um nome',
            'image.image' => 'O ficheiro da categoria tem de ser uma imagem válida.',
            'image.mimes' => 'A imagem da categoria deve estar no formato JPEG, PNG ou WebP.',
            'image.max' => 'A imagem da categoria não pode exceder 2 MB.',
        ]);

        $uploadedNewFile = false;
        if ($request->hasFile('image')) {
            $imageFile = $request->file('image');
            $extension = strtolower($imageFile->extension() ?: $imageFile->getClientOriginalExtension());
            $imageName = Str::uuid()->toString() . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
            $path = $imageFile->storeAs('images/categories', $imageName, 'public');
            $uploadedNewFile = true;
        } else {
            $path = 'images/categories/sc.jpg';
        }

        try {
            $client = app(NodeApiClient::class);
            $client->postAsUser('admin/categories', [
                'description' => $request->description,
                'image' => $path,
            ]);
            $client->clearCategoriesCache();
        } catch (NodeApiException $exception) {
            if ($uploadedNewFile) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            if ($uploadedNewFile) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }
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
        if ((int) Auth::user()->user_type_id !== 1) {
            return redirect('/');
        }

        $request->validate(
            [
                'description' => 'required',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            ],
            [
                'description.required' => 'A categoria deve ter um nome',
                'image.image' => 'O ficheiro da categoria tem de ser uma imagem válida.',
                'image.mimes' => 'A imagem da categoria deve estar no formato JPEG, PNG ou WebP.',
                'image.max' => 'A imagem da categoria não pode exceder 2 MB.',
            ]
        );

        $uploadedNewFile = false;
        $path = null;
        try {
            $client = app(NodeApiClient::class);
            if ($request->hasFile('image')) {
                $imageFile = $request->file('image');
                $extension = strtolower($imageFile->extension() ?: $imageFile->getClientOriginalExtension());
                $imageName = Str::uuid()->toString() . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
                $path = $imageFile->storeAs('images/categories', $imageName, 'public');
                $uploadedNewFile = true;
            } else {
                $current = $client->getAsUser('admin/categories/' . urlencode((string) $id));
                $path = $current['data']['image'];
            }

            $client->putAsUser('admin/categories/' . urlencode((string) $id), [
                'description' => $request->description,
                'image' => $path,
            ]);
            $client->clearCategoriesCache();
        } catch (NodeApiException $exception) {
            if ($uploadedNewFile && $path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            if ($uploadedNewFile && $path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            }
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        return redirect()->to('/admin/categories');
    }

    public function destroy($id)
    {
        if ((int) Auth::user()->user_type_id !== 1) {
            return redirect('/');
        }

        try {
            $client = app(NodeApiClient::class);
            $client->deleteAsUser('admin/categories/' . urlencode((string) $id));
            $client->clearCategoriesCache();
        } catch (NodeApiException $exception) {
            return redirect()->to('/admin/categories')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->to('/admin/categories')->with('toast_error', $exception->getMessage());
        }
        return redirect()->to('/admin/categories')->with('toast_success', 'Categoria Apagada');
    }
}
