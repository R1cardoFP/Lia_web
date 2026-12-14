<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    protected $redirectTo = '/';
    protected $pendingApiToken = null;

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    protected function attemptLogin(Request $request)
    {
        try {
            $response = app(NodeApiClient::class)->post('login', [
                'email' => $request->input($this->username()),
                'password' => $request->input('password'),
                'device_name' => 'LIA_Web',
            ]);
        } catch (NodeApiException $exception) {
            if (in_array($exception->getCode(), [401, 422], true)) {
                return false;
            }
            throw ValidationException::withMessages([
                $this->username() => [$exception->getMessage()],
            ]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                $this->username() => [$exception->getMessage()],
            ]);
        }

        $userId = isset($response['user']['id']) ? (int) $response['user']['id'] : 0;
        if ($userId <= 0) {
            return false;
        }

        $this->pendingApiToken = isset($response['token']) ? $response['token'] : null;
        $loggedUser = $this->guard()->loginUsingId($userId, $request->filled('remember'));

        return (bool) $loggedUser;
    }

    protected function authenticated(Request $request, $user)
    {
        if ($this->pendingApiToken) {
            $request->session()->put('node_api_token', $this->pendingApiToken);
            $this->pendingApiToken = null;
        }
    }

    public function logout(Request $request)
    {
        $token = $request->session()->pull('node_api_token');
        if (is_string($token) && $token !== '') {
            try {
                app(NodeApiClient::class)->post('logout', [], $token);
            } catch (RuntimeException $exception) {
                // Mantém o encerramento da sessão web mesmo se o token já tiver expirado
            }
        }

        $this->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->loggedOut($request) ?: redirect('/');
    }
}
