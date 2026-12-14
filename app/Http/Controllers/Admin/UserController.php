<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class UserController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            $response = app(NodeApiClient::class)->getAsUser('admin/users');
            return view('admin.users.index', ['users' => $this->objects($response['data'] ?? [])]);
        }
        return redirect('/');
    }

    public function show($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            try {
                $response = app(NodeApiClient::class)->getAsUser('admin/users/' . urlencode((string) $id));
            } catch (NodeApiException $exception) {
                return redirect('/admin/users')->with('toast_error', $exception->getMessage());
            }
            $data = $response['data'] ?? [];
            return view('admin.users.show', [
                'user' => (object) $data['user'],
                'reserves' => $this->objects($data['reserves'] ?? []),
            ]);
        }
        return redirect('/');
    }

    public function edit($id)
    {
        if (Auth::user()->user_type_id == 1 || Auth::user()->user_type_id == 2) {
            try {
                $response = app(NodeApiClient::class)->getAsUser('admin/users/' . urlencode((string) $id));
            } catch (NodeApiException $exception) {
                return redirect('/admin/users')->with('toast_error', $exception->getMessage());
            }
            $data = $response['data'] ?? [];
            return view('admin.users.edit', [
                'user' => (object) $data['user'],
                'user_types' => $this->objects($data['user_types'] ?? []),
            ]);
        }
        return redirect('/');
    }

    public function update(Request $request, $id)
    {
        try {
            app(NodeApiClient::class)->putAsUser('admin/users/' . urlencode((string) $id), [
                'user_type_id' => $request->input('user_type_id'),
            ]);
        } catch (NodeApiException $exception) {
            if ($exception->getCode() === 409) {
                return redirect(route('user.edit', $id))->with('toast_error', $exception->getMessage());
            }
            return redirect(route('user.edit', $id))->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect(route('user.edit', $id))->withInput()->with('toast_error', $exception->getMessage());
        }
        return redirect(route('user.show', $id));
    }

    private function objects(array $rows)
    {
        return collect($rows)->map(function ($row) {
            return (object) $row;
        });
    }
}
