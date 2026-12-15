<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\NodeApiException;
use App\Http\Controllers\Controller;
use App\Services\NodeApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class DisponibilidadeController extends Controller
{
    public function index()
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser('admin/availability', ['purge_expired' => 1]);
            $agrupados = [];
            foreach ($response['data'] ?? [] as $row) {
                $horario = (object) $row;
                if ($horario->entredatas) {
                    $agrupados[$horario->entredatas] = $horario;
                } else {
                    $agrupados[] = $horario;
                }
            }
            return view('admin.disponibilidade.info', ['horarios' => array_values($agrupados)]);
        }
        return redirect('/');
    }

    public function create()
    {
        if (Auth::user()->user_type_id == 1) {
            $response = app(NodeApiClient::class)->getAsUser('admin/availability');
            return view('admin.disponibilidade.create', [
                'horarios' => $this->objects($response['data'] ?? []),
            ]);
        }
        return redirect('/');
    }

    public function edit($id)
    {
        if (Auth::user()->user_type_id == 1) {
            try {
                $response = app(NodeApiClient::class)->getAsUser(
                    'admin/availability/' . urlencode((string) $id)
                );
            } catch (NodeApiException $exception) {
                return redirect('admin/disponibilidade')->with('toast_error', $exception->getMessage());
            }
            return view('admin.disponibilidade.edit', ['horario' => (object) $response['data']]);
        }
        return redirect('/');
    }

    public function update(Request $request, $id)
    {
        $request->validate(
            ['descricao' => 'required'],
            ['descricao.required' => 'É necessário introduzir uma descrição!']
        );

        try {
            app(NodeApiClient::class)->putAsUser(
                'admin/availability/' . urlencode((string) $id),
                ['descricao' => $request->descricao]
            );
        } catch (NodeApiException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }
        return redirect()->route('disponibilidade.info')->with('toast_success', 'Horário Atualizado!');
    }

    public function destroy($id)
    {
        try {
            app(NodeApiClient::class)->deleteAsUser(
                'admin/availability/' . urlencode((string) $id)
            );
        } catch (NodeApiException $exception) {
            return redirect('admin/disponibilidade')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('admin/disponibilidade')->with('toast_error', $exception->getMessage());
        }
        return redirect('admin/disponibilidade')->with('toast_success', 'Horário eliminado!');
    }

    public function destroyAll()
    {
        try {
            app(NodeApiClient::class)->deleteAsUser('admin/availability');
        } catch (NodeApiException $exception) {
            return redirect('admin/disponibilidade')->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect('admin/disponibilidade')->with('toast_error', $exception->getMessage());
        }
        return redirect('admin/disponibilidade')->with('toast_success', 'Horários Eliminados!');
    }

    public function store(Request $request)
    {
        $request->validate(
            [
                'tipo' => 'required|in:unico,recorrente,entredatas',
                'descricao' => 'required',
                'data' => 'required_if:tipo,unico|date_format:Y-m-d|nullable',
                'dia_semana' => 'required_if:tipo,recorrente|integer|between:0,6|nullable',
                'semanas' => 'required_if:tipo,recorrente|integer|min:1|nullable',
                'data_inicio' => 'required_if:tipo,entredatas|date_format:Y-m-d|before_or_equal:data_fim|nullable',
                'data_fim' => 'required_if:tipo,entredatas|date_format:Y-m-d|after_or_equal:data_inicio|nullable',
            ],
            [
                'tipo.required' => 'É necessário escolher um tipo de horário!',
                'tipo.in' => 'É necessário escolher um tipo de horário válido!',
                'data.required_if' => 'É necessário introduzir uma data!',
                'data.date_format' => 'A data deve ser válida!',
                'dia_semana.required_if' => 'É necessário escolher um dia da semana!',
                'dia_semana.integer' => 'O dia da semana deve ser um número válido!',
                'dia_semana.between' => 'O dia da semana deve estar entre 0 (Domingo) e 6 (Sábado)!',
                'semanas.required_if' => 'É necessário introduzir o número de semanas!',
                'semanas.integer' => 'O número de semanas deve ser um número válido!',
                'semanas.min' => 'O número de semanas deve ser pelo menos 1!',
                'data_inicio.required_if' => 'É necessário introduzir uma data de início!',
                'data_inicio.date_format' => 'A data de início deve ser uma data válida!',
                'data_inicio.before_or_equal' => 'A data de início deve ser antes ou igual à data de fim!',
                'data_fim.required_if' => 'É necessário introduzir uma data de fim!',
                'data_fim.date_format' => 'A data de fim deve ser uma data válida!',
                'data_fim.after_or_equal' => 'A data de fim deve ser depois ou igual à data de início!',
                'descricao.required' => 'É necessário introduzir uma descrição!',
            ]
        );

        try {
            app(NodeApiClient::class)->postAsUser('admin/availability', [
                'tipo' => $request->tipo,
                'descricao' => $request->descricao,
                'data' => $request->data,
                'dia_semana' => $request->dia_semana,
                'semanas' => $request->semanas,
                'data_inicio' => $request->data_inicio,
                'data_fim' => $request->data_fim,
            ]);
        } catch (NodeApiException $exception) {
            if ($exception->getCode() === 422 && !empty($exception->getErrors())) {
                return redirect()->back()->withInput()->withErrors($exception->getErrors());
            }
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        } catch (RuntimeException $exception) {
            return redirect()->back()->withInput()->with('toast_error', $exception->getMessage());
        }

        $message = $request->tipo === 'unico' ? 'Horário Criado' : 'Horários Criados';
        return redirect('admin/disponibilidade')->with('toast_success', $message);
    }

    private function objects(array $rows)
    {
        return collect($rows)->map(function ($row) {
            return (object) $row;
        });
    }
}
