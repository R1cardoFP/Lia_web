<?php

namespace App\Services;

use RuntimeException;

class NodeApiClient
{
    public function get($path, array $parameters = [])
    {
        $baseUrl = rtrim(config('services.node_api.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('NODE_API_URL não está configurado.');
        }

        $url = $baseUrl . '/' . ltrim($path, '/');
        if (!empty($parameters)) {
            $url .= '?' . http_build_query($parameters);
        }

        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Não foi possível iniciar o cliente HTTP para a API Node.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
        ]);

        $responseBody = curl_exec($curl);
        $curlError = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($responseBody === false) {
            throw new RuntimeException('A API Node não respondeu: ' . $curlError);
        }

        $decodedBody = json_decode($responseBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('A API Node devolveu uma resposta JSON inválida.');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $decodedBody['message'] ?? 'Erro ao carregar dados da API Node.';
            throw new RuntimeException($message, $statusCode);
        }

        return $decodedBody;
    }

    public function post($path, array $data, $token)
    {
        $baseUrl = rtrim(config('services.node_api.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('NODE_API_URL não está configurado.');
        }

        $url = $baseUrl . '/' . ltrim($path, '/');
        $requestBody = json_encode($data);
        if ($requestBody === false) {
            throw new RuntimeException('Não foi possível preparar os dados para a API Node.');
        }

        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Não foi possível iniciar o cliente HTTP para a API Node.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $requestBody,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
        ]);

        $responseBody = curl_exec($curl);
        $curlError = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($responseBody === false) {
            throw new RuntimeException('A API Node não respondeu: ' . $curlError);
        }

        $decodedBody = json_decode($responseBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('A API Node devolveu uma resposta JSON inválida.');
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $decodedBody['message'] ?? 'Erro ao enviar dados para a API Node.';
            throw new RuntimeException($message, $statusCode);
        }

        return $decodedBody;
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
}
