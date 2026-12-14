@extends('index')

@section('content')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/shepherd.js/dist/css/shepherd.css">
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pikaday/pikaday.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/pikaday/css/pikaday.css">

<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                @if (session()->has('reserve'))
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a href="{{ route('user.kits.disponivel') }}">Kits Disponíveis</a></li>
                <li><a class="current" href="#">{{ $kit->name }}</a></li>
                @else
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a href="{{ route('user.kits.index') }}">Todos os Kits</a></li>
                <li><a class="current" href="#">{{ $kit->name }}</a></li>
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
                <div class="col-12 col-sm-6 mb-1">
                    @include('user.partials.catalog-image', [
                        'image' => $kit->image,
                        'alt' => $kit->name,
                        'classes' => 'w-100',
                        'imageStyle' => 'border-radius: 10px;',
                        'placeholderStyle' => 'min-height: 320px; border-radius: 10px;',
                    ])
                </div>
                <div class="col-12 col-sm-6">
                    <h3 class="my-3">{{ $kit->name }}</h3>
                    <hr>
                    <h5 class="mb-3 font-weight-bold">O que vem neste Kit?</h5>
                    
                    @if($kitUnityExemplo && $kitUnityExemplo->itemUnities->count() > 0)
                        <ul class="list-group list-group-flush mb-4">
                            @foreach($kitUnityExemplo->itemUnities as $itemUnity)
                                <li class="list-group-item d-flex justify-content-between align-items-center bg-transparent px-0 border-bottom-0 pb-1 pt-1">
                                    <span>
                                        
                                        {{ $itemUnity->item->nome }}
                                    </span>
                                    <small class="text-muted">{{ $itemUnity->item->model ?? '' }}</small>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="alert alert-light border text-muted small shadow-sm mb-4">
                            <i class="fas fa-info-circle mr-2"></i> O conteúdo detalhado deste kit não está especificado no momento.
                        </div>
                    @endif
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
                        'start' => $reserva['start_date'],
                        'end' => $reserva['end_date']
                        ];
                        }
                        @endphp
                       
                    </div>
                    <hr>
                    <div class="row" style="display: flex; justify-content: space-between; align-items: center; text-align: center; padding: 10px; margin: 10px 0;">
                        <div class="col-3" style="flex: 1;">
                            <h4>Preço <i class="fas fa-info-circle" data-toggle="popover" data-trigger="hover" title="Informação de Preço" data-content="Este é o preço por dia do kit."></i></h4>
                            <h6>{{number_format($kit->price_day, 2, ',', '.')}} € / dia</h6>
                        </div>
                            <div class="col-4" style="flex: 1;">
                            <h4>Disponíveis</h4>
                            <h6 id="contador-disponivel">
                                {{-- 1. ALTERAÇÃO NO TEXTO --}}
                                @if(session()->has('reserve'))
                                    {{ $quantidadeDisponivel }} Unid. (Nestas datas)
                                @else
                                    {{ $kitCount }} Unid. Total
                                @endif
                            </h6>
                        </div>
                        <div class="col-4" style="flex: 1; text-align: right;">
                            @if(session()->has('reserve'))
                                {{-- Tem reserva: Mostra o formulário normal --}}
                                    <form id="form-reservar" action="{{ route('kit.add', ['id' => $kit->id]) }}" method="post" style="display: flex; justify-content: flex-end;">
                                    @csrf
                                    @method('POST')
                                    <div class="form-group" style="margin-right: 10px; margin-top: 15px;">
                                        <input type="number" name="quantity" id="quantity" class="form-control" min="1" max="{{ $quantidadeDisponivel }}" value="{{ $quantidadeDisponivel > 0 ? 1 : 0 }}" {{ $quantidadeDisponivel <= 0 ? 'disabled' : '' }} style="width: 50px;">
                                    </div>
                                    <button type="submit" class="btn btn-outline-dark" id="kit" style="margin-top: 15px;" {{ $quantidadeDisponivel <= 0 ? 'disabled' : '' }}>
                                        <i class="fas fa-cart-plus fa-lg mr-2"></i>
                                        Adicionar
                                    </button>
                                </form>
                            @else
                                {{-- NÃO tem reserva: Mostra um botão de aviso --}}
                                <div style="margin-top: 15px; display: flex; justify-content: flex-end;">
                                    <button type="button" class="btn btn-outline-secondary" onclick="alert('Por favor, inicie uma reserva primeiro (no menu lateral Reservas) para poder adicionar equipamentos ao carrinho.')">
                                        <i class="fas fa-cart-arrow-down fa-lg mr-2"></i>
                                        Reservar
                                    </button>
                                </div>
                            @endif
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
            cancelIcon: {
                enabled: true
            },
            classes: 'shepherd-theme-arrows',
            modalOverlayOpeningPadding: 5,
            modalOverlayOpeningRadius: 5
        }
    });

    tour.addStep({
        title: 'Kit - Etapa 4/5',
        text: 'Se deseja adicionar este kit à sua reserva, clique em "Reservar" (Para tal efeito, é necessário efetuar/começar uma reserva antes). Para finalizar, basta ir à página "Reserva".',
        attachTo: {
            element: '#kit',
            on: 'left'
        },
        buttons: [
            {
                text: 'Terminar',
                action: tour.complete
            }
        ]
    });

    // Botão para iniciar o tutorial
    document.getElementById('start-tutorial').addEventListener('click', function () {
        tour.start();
    });
});

</script>
<script>
    $(document).ready(function() {
        $('[data-toggle="popover"]').popover();
    });

    var ptDate = {
        previousMonth: 'Mês Anterior',
        nextMonth: 'Próximo Mês',
        months: ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'],
        weekdays: ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'],
        weekdaysShort: ['Dom', '2ª', '3ª', '4ª', '5ª', '6ª', 'Sab']
    };

    var reservas = @json($reservasJS);

    function parseDate(dateStr) {
        var parts = dateStr.split('/');
        return new Date(parts[2], parts[1] - 1, parts[0]);
    }

    var parsedReservas = reservas.map(function(reserva) {
        return {
            start: parseDate(reserva.start),
            end: parseDate(reserva.end)
        };
    });

    var picker = new Pikaday({
        field: document.getElementById('datepicker'),
        i18n: ptDate,
        bound: false,
        minDate: new Date(),
        onDraw: function() {
            // Seleciona todos os botões do Pikaday
            var days = document.querySelectorAll('.pika-button');

            // Itera sobre cada botão para verificar se está dentro de algum intervalo de reserva
            days.forEach(function(day) {
                var year = day.getAttribute('data-pika-year');
                var month = day.getAttribute('data-pika-month');
                var dayNum = day.getAttribute('data-pika-day');
                var dayDate = new Date(year, month, dayNum);

                var isHighlighted = false;

                // Verifica se o dia está dentro de algum intervalo de reserva
                parsedReservas.forEach(function(reserva) {
                    var start = reserva.start;
                    var end = reserva.end;

                    if (dayDate >= start && dayDate <= end) {
                        isHighlighted = true;
                    }
                });

                // Adiciona ou remove a classe 'has-event' com base na verificação
                if (isHighlighted) {
                    day.classList.add('has-event');
                } else {
                    day.classList.remove('has-event');
                }
            });

            // Define o z-index do container do Pikaday
            document.querySelector('.pika-single').style.zIndex = '1';
        }
    });
</script>


<script>
$('#form-reservar').on('submit', function (e) {
    e.preventDefault();

    var form = $(this);
    var quantidade = parseInt($('#quantity').val());
    
    var textoDisponivel = $('#contador-disponivel').text();
    var disponivel = parseInt(textoDisponivel.replace(/[^0-9]/g, ''));

    $.ajax({
        type : 'POST',
        url  : form.attr('action'),
        data : form.serialize(),
        success: function (response) {
            
            var novoDisponivel = disponivel - quantidade;
            if (novoDisponivel < 0) novoDisponivel = 0;
            
            $('#contador-disponivel').text(novoDisponivel + ' Unid. (Nestas datas)');
            $('#quantity').attr('max', novoDisponivel);
            
            if (novoDisponivel <= 0) {
                $('#quantity').val(0).prop('disabled', true);
                $('#kit').prop('disabled', true); // Bloqueia o botão do kit
            } else {
                $('#quantity').val(1);
            }

            alert('Kit adicionado ao carrinho!');
        },
        error: function (xhr) {
            window.location.reload();
        }
    });
});
</script>
@endsection