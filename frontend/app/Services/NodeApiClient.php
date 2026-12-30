<?php

namespace App\Services;

use App\Exceptions\NodeApiException;
use CURLFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class NodeApiClient
{
    protected $cachedCategories = null;

    public function get($path, array $parameters = [], $token = null, $timeout = 15)
    {
        return $this->send('GET', $path, [
            'query' => $parameters,
            'token' => $token,
            'timeout' => $timeout,
        ]);
    }

    public function post($path, array $data = [], $token = null, $timeout = 15)
    {
        return $this->send('POST', $path, [
            'json' => $data,
            'token' => $token,
            'timeout' => $timeout,
        ]);
    }

    public function put($path, array $data = [], $token = null)
    {
        return $this->send('PUT', $path, [
            'json' => $data,
            'token' => $token,
        ]);
    }

    public function delete($path, array $data = [], $token = null)
    {
        return $this->send('DELETE', $path, [
            'json' => $data,
            'token' => $token,
        ]);
    }

    public function postMultipart($path, array $fields = [], array $files = [], $token = null)
    {
        $payload = [];
        foreach ($fields as $key => $value) {
            if ($value !== null) {
                $payload[$key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }

        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $payload[$key] = new CURLFile(
                    $file->getRealPath(),
                    $file->getMimeType() ?: 'application/octet-stream',
                    $file->getClientOriginalName()
                );
            }
        }

        return $this->send('POST', $path, [
            'multipart' => $payload,
            'token' => $token,
        ]);
    }

    public function getAsUser($path, array $parameters = [], $timeout = 15)
    {
        return $this->withUserToken(function ($token) use ($path, $parameters, $timeout) {
            return $this->get($path, $parameters, $token, $timeout);
        });
    }

    public function postAsUser($path, array $data = [], $timeout = 15)
    {
        return $this->withUserToken(function ($token) use ($path, $data, $timeout) {
            return $this->post($path, $data, $token, $timeout);
        });
    }

    public function putAsUser($path, array $data = [])
    {
        return $this->withUserToken(function ($token) use ($path, $data) {
            return $this->put($path, $data, $token);
        });
    }

    public function deleteAsUser($path, array $data = [])
    {
        return $this->withUserToken(function ($token) use ($path, $data) {
            return $this->delete($path, $data, $token);
        });
    }

    public function postMultipartAsUser($path, array $fields = [], array $files = [])
    {
        return $this->withUserToken(function ($token) use ($path, $fields, $files) {
            return $this->postMultipart($path, $fields, $files, $token);
        });
    }

    public function getCategories($refresh = false)
    {
        if (!$refresh && $this->cachedCategories !== null) {
            return $this->cachedCategories;
        }

        $response = $this->get('categorias');
        $rows = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $this->cachedCategories = collect($rows)->map(function ($row) {
            return (object) $row;
        });

        return $this->cachedCategories;
    }

    public function clearCategoriesCache()
    {
        $this->cachedCategories = null;
    }

    public function getCatalog(array $parameters = [])
    {
        $parameters['page'] = 1;
        $catalog = null;
        $items = [];

        do {
            $response = $this->get('catalogo', $parameters);
            $data = $response['data'] ?? null;
            if (!is_array($data) || !isset($data['itens']) || !is_array($data['itens'])) {
                throw new RuntimeException('A API Node devolveu um catálogo inválido.');
            }

            if ($catalog === null) {
                $catalog = $response;
            }
            $items = array_merge($items, $data['itens']);
            $hasMore = !empty($data['paginacao']['tem_mais']);
            $parameters['page']++;
        } while ($hasMore);

        $catalog['data']['itens'] = $items;
        $catalog['data']['paginacao']['pagina_atual'] = 1;
        $catalog['data']['paginacao']['tem_mais'] = false;

        return $catalog;
    }

    protected function withUserToken(callable $callback)
    {
        $sessionToken = session('node_api_token');
        if (is_string($sessionToken) && $sessionToken !== '') {
            try {
                return $callback($sessionToken);
            } catch (NodeApiException $exception) {
                if ($exception->getCode() !== 401) {
                    throw $exception;
                }
                session()->forget('node_api_token');
            }
        }

        $user = Auth::user();
        if (!$user) {
            throw new NodeApiException('Sessão não autenticada.', 401);
        }

        $tempToken = $user->createToken('web_request');
        try {
            return $callback($tempToken->plainTextToken);
        } finally {
            $tempToken->accessToken->delete();
        }
    }

    protected function send($method, $path, array $options = [])
    {
        $baseUrl = rtrim((string) config('services.node_api.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('NODE_API_URL não está configurado.');
        }

        $url = $baseUrl . '/' . ltrim($path, '/');
        if (!empty($options['query'])) {
            $url .= '?' . http_build_query($options['query']);
        }

        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Não foi possível iniciar o cliente HTTP para a API Node.');
        }

        $headers = ['Accept: application/json'];
        if (!empty($options['token'])) {
            $headers[] = 'Authorization: Bearer ' . $options['token'];
        }

        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $options['timeout'] ?? 15,
        ];

        if (array_key_exists('multipart', $options)) {
            $curlOptions[CURLOPT_POSTFIELDS] = $options['multipart'];
        } elseif (array_key_exists('json', $options) && $method !== 'GET') {
            $requestBody = json_encode($options['json']);
            if ($requestBody === false) {
                curl_close($curl);
                throw new RuntimeException('Não foi possível preparar os dados para a API Node.');
            }
            $headers[] = 'Content-Type: application/json';
            $curlOptions[CURLOPT_POSTFIELDS] = $requestBody;
        }

        $curlOptions[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($curl, $curlOptions);

        $responseBody = curl_exec($curl);
        $curlError = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($responseBody === false) {
            throw new RuntimeException('A API Node não respondeu: ' . $curlError);
        }

        $decodedBody = json_decode($responseBody, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedBody)) {
            throw new RuntimeException('A API Node devolveu uma resposta JSON inválida.');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $errors = isset($decodedBody['errors']) && is_array($decodedBody['errors'])
                ? $decodedBody['errors']
                : [];
            $message = isset($decodedBody['message']) ? $decodedBody['message'] : 'Erro na comunicação com a API Node.';
            if (!empty($errors) && in_array($message, ['The given data was invalid.', 'Os dados fornecidos são inválidos.'], true)) {
                $firstGroup = reset($errors);
                if (is_array($firstGroup) && !empty($firstGroup[0])) {
                    $message = $firstGroup[0];
                }
            }
            throw new NodeApiException($message, $statusCode, $errors, $decodedBody);
        }

        return $decodedBody;
    }
}
