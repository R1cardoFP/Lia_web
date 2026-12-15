<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RegisterController extends Controller
{
    use RegistersUsers;

    protected $redirectTo = '/';

    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'digits:9'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'phone.required' => 'Indique o telemóvel.',
            'phone.digits' => 'O telemóvel deve ter exatamente 9 dígitos.',
        ]);
    }

    public function register(Request $request)
    {
        $this->validator($request->all())->validate();

        try {
            $response = app(NodeApiClient::class)->post('register', [
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'password' => $request->input('password'),
                'phone' => $request->input('phone'),
                'device_name' => 'LIA_Web',
            ]);
        } catch (NodeApiException $exception) {
            $errors = $exception->getErrors();
            if (!empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
            throw ValidationException::withMessages([
                'email' => [$exception->getMessage()],
            ]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'email' => [$exception->getMessage()],
            ]);
        }

        $userId = isset($response['user']['id']) ? (int) $response['user']['id'] : 0;
        $user = $this->guard()->loginUsingId($userId);
        if (!empty($response['token'])) {
            $request->session()->put('node_api_token', $response['token']);
        }
        if ($user) {
            event(new Registered($user));
        }

        return $this->registered($request, $user)
            ?: redirect($this->redirectPath());
    }
}
