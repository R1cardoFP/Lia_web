@extends('index')

@section('content')
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pikaday/pikaday.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/pikaday/css/pikaday.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">



<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                @if (session()->has('reserve'))
                    <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                    <li><a href="{{ route('user.categoria.disponivel', $item->categoria_id) }}">{{ $item->itemCategorie->description }}</a></li>
                    <li><a class="current" href="#">{{ $item->nome }}</a></li>
                @else
                    <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                    <li><a href="{{ route('user.categoria.index', $item->categoria_id) }}">{{ $item->itemCategorie->description }}</a></li>
                    <li><a class="current" href="#">{{ $item->nome }}</a></li>
                @endif
            </ol>
        </div>
        <button id="start-tutorial" class="btn btn-info" style="float: right; margin-right: 10px;">Ajuda</button>
    </nav>
</div>

<br>

<div class="container">
    <div class="card card-solid">
        <div class="card-body">
            <div class="row">

               
                <div class="col-12 col-sm-6 mt-4">
                    @include('user.partials.catalog-image', [
                        'image' => $item->image,
                        'alt' => $item->nome,
                        'classes' => 'w-100',
                        'imageStyle' => 'border-radius: 10px;',
                        'placeholderStyle' => 'min-height: 320px; border-radius: 10px;',
                    ])
                </div>

                
                <div class="col-12 col-sm-6">
                    <h3 class="my-3">{{ $item->nome }}</h3>
                     <hr>
                    <p>Modelo: {{ $item->model }}</p>

                    <p>Categoria: {{ $item->itemCategorie->description ?? 'Sem Categoria' }}</p>

                    <p>Observação: {{ $item->observation ?? 'Nenhuma observação'}}</p>
                    <p>Acessórios: {{ $item->acessorio ?? 'Nenhum acessório registado'}}</p>
                  
                    

                    <hr>

                  
                    <div class="container d-flex justify-content-center align-items-center text-center flex-column" id="calendar">
                        <p class="align-self-start mb-2">Disponibilidade:</p>
                        <div id="datepicker"></div>
                       


                        @if (count($reservas) > 0)
                    <small class="mt-2">
                        <strong class="text-danger">Importante:</strong> Não existe stock nos dias assinalados a cinzento.
                    </small>
                    @else
                    <small class="mt-2"> Não existem reservas registadas deste item, todos os dias estão disponíveis.</small>
                        
                    @endif


                        @php
                            $reservasJS = [];
                            foreach ($reservas as $reserva) {
                                $reservasJS[] = [
                                    'start'      => $reserva['start_date'],
                                    'end'        => $reserva['end_date'],
                                    'ciclica_id' => $reserva['ciclica_id'] ?? 1,
                                ];
                            }
                        @endphp
                       
                    </div>

                    <hr>
                    @php
                        $hasDates = !empty(session('reserve.start_date')) && !empty(session('reserve.end_date'));
                        $emCarrinho = (int) data_get(session('reserve.items'), $item->id . '.quantity', 0);
                        $restanteParaAdicionar = max(0, (int) $quantidadeDisponivel - $emCarrinho);
                    @endphp
                    <div class="row" style="display: flex; justify-content: space-between; align-items: center; text-align: center; padding: 10px; margin: 10px 0;">

                        <div class="col-3" style="flex: 1;">
                            <h4>Preço</h4>
                            <h6>{{ is_numeric($item->price_day) ? number_format($item->price_day, 2, ',', '.') . ' € / dia' : 'Sob consulta' }}</h6>
                        </div>

                        <div class="col-4" style="flex: 1;">
                            <h4>Disponíveis</h4>
                            <h6 id="contador-disponivel">
                                @if($hasDates)
                                    {{ $restanteParaAdicionar }} Unid. (Nestas datas)
                                @else
                                    {{ $restanteParaAdicionar }} Unid. Disponíveis
                                @endif
                            </h6>
                        </div>

                       <div class="col-4" style="flex: 1; text-align: right;">
                            @auth
                                <form id="form-reservar"
                                      class="js-cart-form"
                                      data-counter="#contador-disponivel"
                                      data-qty-input="#quantity"
                                      data-has-dates="{{ $hasDates ? '1' : '' }}"
                                      action="{{ route('item.add', ['id' => $item->id]) }}"
                                      method="post"
                                      style="display: flex; justify-content: flex-end; align-items: center;">
                                    @csrf
                                    <div class="form-group mb-0" style="margin-right: 10px;">
                                        <input type="number" name="quantity" id="quantity" class="form-control"
                                               min="1" max="{{ $restanteParaAdicionar }}"
                                               value="{{ $restanteParaAdicionar > 0 ? 1 : 0 }}"
                                               {{ $restanteParaAdicionar <= 0 ? 'disabled' : '' }}
                                               style="width: 65px;">
                                    </div>
                                    <button type="submit" class="btn btn-dark" id="item" {{ $restanteParaAdicionar <= 0 ? 'disabled' : '' }}>
                                        <i class="bi bi-cart-plus mr-1"></i>
                                        Adicionar
                                    </button>
                                </form>
                            @else
                                <div style="display: flex; justify-content: flex-end;">
                                    <a href="{{ route('login') }}" class="btn btn-dark" id="item">
                                        <i class="bi bi-cart-plus mr-1"></i>
                                        Entrar p/ Reservar
                                    </a>
                                </div>
                            @endauth
                        </div>

                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/shepherd.js/dist/js/shepherd.min.js"></script>


<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tour = new Shepherd.Tour({
            defaultStepOptions: {
                scrollTo: true,
                cancelIcon: { enabled: true },
                classes: 'shepherd-theme-arrows',
                modalOverlayOpeningPadding: 5,
                modalOverlayOpeningRadius: 5
            }
        });

        tour.addStep({
            title: 'Adicionar ao carrinho - Etapa 1/1',
            text: @json(!Auth::check()
                ? 'Entre na sua conta para reservar. Depois escolha a quantidade e adicione o item ao carrinho.'
                : ($restanteParaAdicionar > 0
                    ? 'Confira a disponibilidade, escolha a quantidade e clique em "Adicionar". No carrinho, indique as datas e os restantes dados da reserva; também pode guardar as datas antes para filtrar o catálogo.'
                    : 'Não há unidades disponíveis para adicionar neste momento. Altere as datas no carrinho e volte a consultar a disponibilidade.')),
            attachTo: { element: '#item', on: 'left' },
            buttons: [{ text: 'Terminar', action: tour.complete }]
        });

        document.getElementById('start-tutorial').addEventListener('click', function () {
            tour.start();
        });
    });
</script>


<script>
    $(document).ready(function () {
        $('[data-toggle="popover"]').popover();
    });

    var ptDate = {
        previousMonth : 'Mês Anterior',
        nextMonth     : 'Próximo Mês',
        months        : ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'],
        weekdays      : ['Domingo','Segunda','Terça','Quarta','Quinta','Sexta','Sábado'],
        weekdaysShort : ['Dom','2ª','3ª','4ª','5ª','6ª','Sab']
    };

    // Recebemos o array já processado e limpo pelo Controlador!
    var reservas = @json($reservas);

    function parseDate(dateStr) {
        var parts = dateStr.split('/');
        return new Date(parts[2], parts[1] - 1, parts[0], 0, 0, 0);
    }

    var parsedReservas = reservas.map(function (reserva) {
        return {
            start: parseDate(reserva.start_date),
            end: parseDate(reserva.end_date)
        };
    });

    var picker = new Pikaday({
        field   : document.getElementById('datepicker'),
        i18n    : ptDate,
        bound   : false,
        minDate : new Date(),
        onDraw  : function () {
            var days = document.querySelectorAll('.pika-button');

            days.forEach(function (day) {
                var year    = day.getAttribute('data-pika-year');
                var month   = day.getAttribute('data-pika-month');
                var dayNum  = day.getAttribute('data-pika-day');
                var dayDate = new Date(year, month, dayNum, 0, 0, 0);

                var isHighlighted = false;

                // Verifica se este dia bate certo com algum dia esgotado
                parsedReservas.forEach(function (reserva) {
                    if (dayDate >= reserva.start && dayDate <= reserva.end) {
                        isHighlighted = true;
                    }
                });

                if (isHighlighted) {
                    day.classList.add('has-event');
                    day.title = "Stock esgotado neste dia"; // Adiciona um pequeno tooltip
                } else {
                    day.classList.remove('has-event');
                }
            });

            document.querySelector('.pika-single').style.zIndex = '1';
        }
    });
</script>


@endsection