@extends('adminlte::page')

@section('title', 'Centros de Custo')

@section('content')
<br>

    <div class="container-fluid">
        <table id="reserves" class="table table-hover">
            <thead>
                <tr>
                    <th>
                        Nome
                    </th>
                    <th>
                        Custo Total
                    </th>
                    <th>
                        Em Débito
                    </th>
                    <th>
                        Utilizadores autorizados
                    </th>
                    <th>
                        Estado
                    </th>
                    <th class="no-sort"></th>
                    <th class="no-sort"></th>
                    <th class="no-sort"></th>
                    <th class="no-sort"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($centros as $centro)
                    <tr>
                        <td>
                            {{ $centro->name }}
                        </td>
                        <td>
                            {{ number_format($centro->total_cost, 2, ',', '.') }} €
                        </td>
                        <td>
                            {{ number_format($centro->total_debt, 2, ',', '.') }} €
                        </td>
                        <td>
                        @php($firstAuthorizedUser = true)
                        @foreach ($cost_center_user as $center_user)
                            @foreach ($users as $user)
                                @if ($center_user->user_id == $user->id && $centro->id == $center_user->cost_center_id)
                                    @if (!$firstAuthorizedUser), @endif{{ $user->name }}
                                    @php($firstAuthorizedUser = false)
                                @endif
                            @endforeach
                        @endforeach
                        </td>
                        @php($centroAtivo = (int) ($centro->active ?? 1) === 1)
                        <td>
                            @if ($centroAtivo)
                                <span class="badge badge-success">Ativo</span>
                            @else
                                <span class="badge badge-secondary">Inativo</span>
                            @endif
                        </td>
                        <td>
                            <a href="{{ route('centro.edit', $centro->id) }}" class="btn btn-primary" style="width: 140px;">Editar</a>
                        </td>
                        <td>
                            <a href="{{ route('centro.reservas', $centro->id) }}" class="btn btn-primary" style="width: 140px;">Ver reservas</a>
                        </td>
                        @if($centro->id == 1)
                            <td>
                                <a></a>
                            </td>
                        @elseif ($centroAtivo)
                            <td>
                                <form action="{{ route('centro.destroy', $centro->id) }}" method="POST"
                                    onsubmit="return confirm('Desativar este centro? Deixa de poder ser escolhido em novas reservas, mas as reservas e os valores mantêm-se.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger" style="width: 140px;">Desativar</button>
                                </form>
                            </td>
                        @else
                            <td>
                                <form action="{{ route('centro.activate', $centro->id) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <button type="submit" class="btn btn-warning" style="width: 140px;">Reativar</button>
                                </form>
                            </td>
                        @endif
                        <td>
                            <a href="{{ route('centro.pagar', $centro->id) }}" class="btn btn-success" style="width: 140px;">Pagar</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection

@section('js')
    <script>
        jQuery(function($){
            var table = 
            $('#reserves').DataTable({
                "columnDefs": [{ targets: 'no-sort', orderable: false }]
            });
        })
    </script>
@endsection
