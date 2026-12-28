@extends('index')

@section('content')
<link href="{{ url('/css/custom.css') }}" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js'></script>
<script src='https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.15/index.global.min.js'></script>
<script src='https://cdn.jsdelivr.net/npm/@fullcalendar/daygrid@6.1.15/index.global.min.js'></script>
<script>
const appBaseUrl = @json(url('/')).replace(/\/$/, '');
const appUrl = path => `${appBaseUrl}/${path.replace(/^\/+/, '')}`;

// async function carregarPostos() {
//     try {
//         const response = await fetch('/lia-space/postos'); // Endpoint para obter postos
//         const postos = await response.json();

//         const postoSelect = document.getElementById('posto-select');
//         postos.forEach(posto => {
//             if(posto.space_code != null){
//                 const option = document.createElement('option');
//                 option.value = posto.id;
//                 option.textContent = "Posto " + posto.space_code;
//                 postoSelect.appendChild(option);
//             }
//         });
//     } catch (error) {
//         console.error('Erro ao carregar postos:', error);
//     }
// }

async function carregarPostos(dataSelecionada = '') {
    try {
        const query = dataSelecionada ? `?date=${encodeURIComponent(dataSelecionada)}` : '';
        const response = await fetch(`${appUrl('/lia-space/postos')}${query}`);
        const postos = await response.json();

        const postoSelect = document.getElementById('posto-select');
        const listaEl = document.getElementById('postos-disponibilidade');
        const valorAtual = postoSelect.value;
        postoSelect.innerHTML = '<option value="">Todos os Postos</option>';
        if (listaEl) listaEl.innerHTML = '';

        postos.forEach(posto => {
            if (posto.space_code != null) {
                const option = document.createElement('option');
                option.value = posto.space_code;
                option.textContent = `Posto ${posto.space_code} (${posto.ocupado ? 'Ocupado' : 'Livre'})`;
                postoSelect.appendChild(option);

                if (listaEl) {
                    const badge = document.createElement('span');
                    badge.className = `badge mr-2 mb-2 p-2 ${posto.ocupado ? 'bg-danger text-white' : 'bg-success text-white'}`;
                    badge.textContent = `Posto ${posto.space_code}: ${posto.ocupado ? 'Ocupado' : 'Livre'}`;
                    listaEl.appendChild(badge);
                }
            }
        });
        postoSelect.value = valorAtual;
    } catch (error) {
        console.error('Erro ao carregar postos:', error);
    }
}

function inicializarCalendario() {
    const calendarEl = document.getElementById('calendar');
    const postoSelect = document.getElementById('posto-select');

    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        themeSystem: 'standard',
        contentHeight: 'auto',
        locale: 'pt',
        buttonText: {
            today: 'Hoje',
        },
        dayHeaderClassNames: function () {
            return ['custom-header'];
        },
        events: async function (info, successCallback, failureCallback) {
            try {
                const postoId = postoSelect.value; 
                const response = await fetch(`${appUrl('/lia-space/reservas')}${postoId ? `?id=${postoId}` : ''}`);
                const data = await response.json();

                // Formatar os eventos para o FullCalendar
                const events = data.map(reserva => {
                    return {
                        title: reserva.title, // Nome da reserva
                        bolseiro: reserva.bolseiro,
                        email: reserva.email,
                        start: reserva.start,  // Data de início
                        end: reserva.end,      // Data de término
                        extendedProps: {
                            users: reserva.users,      // Informações do bolseiro
                            equipamentos: reserva.equipamentos, // Equipamentos associados
                        },
                        backgroundColor: reserva.backgroundColor, // Cor de fundo gerada
                        borderColor: reserva.borderColor, // Cor da borda gerada
                    };
                });

                successCallback(events); // Passa os eventos para o FullCalendar
            } catch (error) {
                console.error('Erro ao carregar eventos:', error);
                failureCallback(error);
                window.liaShowToast('Erro ao carregar reservas.', 'error', false);
            }
        },
        eventClick: function (info) {
            // Preencher o modal com os dados da reserva
            const reserva = info.event.extendedProps;

            document.getElementById('modalBolseiro').innerText = reserva.bolseiro || 'Sem bolseiro';
            document.getElementById('modalEmail').innerText = reserva.email || 'N/A';

            function formatDateTimePT(date) {
                if (!date) return 'N/A';
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0'); // Meses começam em 0
                const day = String(date.getDate()).padStart(2, '0');
                const hours = String(date.getHours()).padStart(2, '0');
                const minutes = String(date.getMinutes()).padStart(2, '0');
                // Caso queira segundos, pode adicioná-los:
                // const seconds = String(date.getSeconds()).padStart(2, '0');
                return `${year}/${month}/${day} ${hours}:${minutes}`;
            }

            document.getElementById('modalStartDate').innerText = formatDateTimePT(info.event.start);
            document.getElementById('modalEndDate').innerText = formatDateTimePT(info.event.end);


            // document.getElementById('modalStartDate').innerText = info.event.start.toLocaleString() || 'N/A';
            // document.getElementById('modalEndDate').innerText = info.event.end ? info.event.end.toLocaleString() : 'N/A';

            // const equipamentosList = document.getElementById('modalEquipamentos');
            // equipamentosList.innerHTML = '';
            // if (reserva.equipamentos && reserva.equipamentos.length) {
            //     reserva.equipamentos.forEach(equip => {
            //         const li = document.createElement('li');
            //         li.textContent = equip;
            //         equipamentosList.appendChild(li);
            //     });
            // } else {
            //     equipamentosList.innerHTML = '<li>Sem equipamentos</li>';
            // }

            // Abrir o modal
            var myModal = new bootstrap.Modal(document.getElementById('reservationModal'));
            myModal.show();
        },
    });

    // Recarrega o calendário ao mudar o posto
    postoSelect.addEventListener('change', function () {
        calendar.refetchEvents();
    });

    calendar.render();
}


document.addEventListener('DOMContentLoaded', function () {
    const dataInput = document.getElementById('data-disponibilidade');
    const hoje = new Date().toISOString().slice(0, 10);
    if (dataInput) {
        dataInput.value = hoje;
        dataInput.addEventListener('change', () => carregarPostos(dataInput.value));
    }
    carregarPostos(hoje);
    inicializarCalendario();
});

</script>

<div class="page-title">
    <nav class="breadcrumbs">
        <div class="container d-flex justify-content-between align-items-center">
            <ol class="d-flex mb-0">
                <li><a href="{{ url('/') }}"><i class="bi bi-house"></i></a></li>
                <li><a href="{{ url('/lia-space') }}">Espaço LIA</a></li>
                <li><a class="current" href="#">Calendário</a></li>
            </ol>
        </div>
    </nav>
</div>
<br>
<div class="container-fluid">
    <div class="row">
        <div class="post-select d-flex flex-wrap align-items-center" style="gap: 12px;">
            <label for="posto-select" style="font-size: 14px; font-weight: bold; color: #333;">Selecione um Posto:</label>
            <select id="posto-select">
                <option value="">Todos os Postos</option> <!-- Opção para mostrar tudo -->
            </select>
            <label for="data-disponibilidade" style="font-size: 14px; font-weight: bold; color: #333;">Data:</label>
            <input type="date" id="data-disponibilidade" class="form-control" style="width: auto;">
        </div>
    </div>
    <div id="postos-disponibilidade" class="mt-3 d-flex flex-wrap"></div>
    <br>
    <div id="calendar"></div>

    
    <!-- Modal -->
    <div class="modal fade" id="reservationModal" tabindex="-1" aria-labelledby="reservationModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="reservationModalLabel">Detalhes da Reserva</h5>
                    <!-- <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button> -->
                </div>
                <div class="modal-body">
                    <p><strong>Bolseiro:</strong> <span id="modalBolseiro"></span></p>
                    <p><strong>Email:</strong> <span id="modalEmail"></span></p>
                    <p><strong>Data de Início:</strong> <span id="modalStartDate"></span></p>
                    <p><strong>Data de Término:</strong> <span id="modalEndDate"></span></p>
                    <!-- <p><strong>Equipamentos:</strong></p>
                    <ul id="modalEquipamentos"></ul> -->
                </div>
                <!-- <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                </div> -->
            </div>
        </div>
    </div>

</div>
@endsection