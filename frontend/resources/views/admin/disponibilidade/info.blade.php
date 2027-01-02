@extends('adminlte::page')

@section('title', 'Horários do técnico')

@section('content')
<main class="lia-admin-schedule"
    data-edit-url-template="{{ url('/admin/disponibilidade/__ID__/edit') }}"
    data-delete-url-template="{{ url('/admin/disponibilidade/__ID__') }}">
    <ol class="lia-admin-breadcrumb" aria-label="Navegação estrutural">
        <li><a href="{{ route('admin.home') }}">Painel</a></li>
        <li aria-current="page">Horários do técnico</li>
    </ol>

    <header class="lia-admin-page-heading lia-admin-schedule-heading">
        <h1>Horários do técnico</h1>
        <div>
            <a href="{{ route('disponibilidade.create') }}" class="btn lia-btn-principal">Criar horário</a>
            <form action="{{ route('disponibilidade.destroyAll') }}" method="POST"
                onsubmit="return confirm('Tem certeza que deseja eliminar todos os horários?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn lia-btn-perigo">Apagar todos</button>
            </form>
        </div>
    </header>

    <div class="lia-admin-schedule-layout">
        <section class="lia-admin-schedule-calendar" aria-label="Calendário de atendimento">
            <header class="lia-admin-schedule-month-heading">
                <h2 id="schedule-month" aria-live="polite"></h2>
                <div>
                    <button type="button" id="schedule-previous" aria-label="Mês anterior">&lsaquo;</button>
                    <button type="button" id="schedule-next" aria-label="Mês seguinte">&rsaquo;</button>
                </div>
            </header>
            <div class="lia-admin-schedule-grid" role="group" aria-label="Dias do mês">
                <span>Seg</span>
                <span>Ter</span>
                <span>Qua</span>
                <span>Qui</span>
                <span>Sex</span>
                <span>Sáb</span>
                <span>Dom</span>
                <div id="schedule-days" class="lia-admin-schedule-days"></div>
            </div>
            <div class="lia-admin-schedule-legend" aria-label="Legenda">
                <span><i></i>Com atendimento</span>
                <span><i class="is-selected"></i>Dia escolhido</span>
            </div>
        </section>

        <aside class="lia-admin-schedule-sidebar">
            <section class="lia-admin-schedule-selected" aria-live="polite" aria-label="Horário selecionado">
                <h2 id="schedule-selected-date"></h2>
                <span id="schedule-open-status" class="lia-admin-cost-status is-active" hidden>Aberto</span>
                <p id="schedule-selected-hours"></p>
                <div class="lia-admin-schedule-selected-actions">
                    <a id="schedule-edit" href="#" class="btn lia-btn-editar" hidden>Editar</a>
                    <a id="schedule-delete" href="#" class="btn lia-btn-perigo"
                        onclick="return confirm(this.dataset.confirmacao);" hidden>Apagar</a>
                </div>
            </section>

            <section class="lia-admin-schedule-month-list">
                <h2>Dias com atendimento</h2>
                <p id="schedule-no-days" class="text-muted" hidden>Não há dias com atendimento neste mês.</p>
                <ul id="schedule-days-list"></ul>
            </section>
        </aside>
    </div>

    <details class="lia-admin-schedule-history">
        <summary>Todos os horários</summary>
        <div class="lia-admin-schedule-history-table">
            <table id="disponibilidade" class="table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Horas</th>
                        <th class="no-sort lia-lista-acoes-titulo">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($horarios as $horario)
                        @php
                            $horarioData = $horario->entredatas ?: \Carbon\Carbon::parse($horario->data)->format('d/m/Y');
                            $confirmacaoApagar = 'Apagar o horário de ' . $horarioData . ' (' . $horario->descricao . ')?';
                        @endphp
                        <tr class="lia-admin-schedule-source"
                            data-id="{{ $horario->id }}"
                            data-date="{{ $horario->data }}"
                            data-range="{{ $horario->entredatas }}"
                            data-description="{{ $horario->descricao }}"
                            data-confirmacao="{{ $confirmacaoApagar }}">
                            <td data-label="Data">{{ $horarioData }}</td>
                            <td data-label="Horas">{{ $horario->descricao }}</td>
                            <td data-label="Ações" class="lia-lista-acoes-celula">
                                <div class="lia-lista-acoes">
                                    <a href="{{ route('disponibilidade.edit', $horario->id) }}" class="btn lia-btn-editar lia-btn-lista">Editar</a>
                                    <a href="{{ route('disponibilidade.destroy', $horario->id) }}" class="btn lia-btn-perigo lia-btn-lista"
                                        data-confirmacao="{{ $confirmacaoApagar }}"
                                        onclick="return confirm(this.dataset.confirmacao);">Apagar</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</main>
@endsection

@section('js')
<script>
    (function () {
        var zone = document.querySelector('.lia-admin-schedule');
        var monthHeading = document.getElementById('schedule-month');
        var daysGrid = document.getElementById('schedule-days');
        var daysList = document.getElementById('schedule-days-list');
        var noDaysMessage = document.getElementById('schedule-no-days');
        var selectedDateHeading = document.getElementById('schedule-selected-date');
        var selectedHours = document.getElementById('schedule-selected-hours');
        var status = document.getElementById('schedule-open-status');
        var editLink = document.getElementById('schedule-edit');
        var deleteLink = document.getElementById('schedule-delete');
        var events = Array.prototype.slice.call(zone.querySelectorAll('.lia-admin-schedule-source')).map(function (row) {
            return {
                id: row.dataset.id,
                date: row.dataset.date,
                range: row.dataset.range,
                description: row.dataset.description,
                confirmation: row.dataset.confirmacao
            };
        });
        var eventsByDate = {};
        var today = new Date();
        var visibleMonth = new Date(today.getFullYear(), today.getMonth(), 1);
        var selectedDate = new Date(today.getFullYear(), today.getMonth(), today.getDate());

        function dateKey(date) {
            var month = String(date.getMonth() + 1).padStart(2, '0');
            var day = String(date.getDate()).padStart(2, '0');
            return date.getFullYear() + '-' + month + '-' + day;
        }

        function parseDate(value) {
            var match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
            return match ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null;
        }

        function eventDates(event) {
            var rangeMatch = String(event.range || '').match(/(\d{2})\/(\d{2})\/(\d{4})\s+até\s+(\d{2})\/(\d{2})\/(\d{4})/i);
            if (!rangeMatch) {
                var singleDate = parseDate(event.date);
                return singleDate ? [singleDate] : [];
            }

            var startDate = new Date(Number(rangeMatch[3]), Number(rangeMatch[2]) - 1, Number(rangeMatch[1]));
            var endDate = new Date(Number(rangeMatch[6]), Number(rangeMatch[5]) - 1, Number(rangeMatch[4]));
            var dates = [];
            for (var date = startDate; date <= endDate; date.setDate(date.getDate() + 1)) {
                if (date.getDay() !== 0 && date.getDay() !== 6) {
                    dates.push(new Date(date.getFullYear(), date.getMonth(), date.getDate()));
                }
            }
            return dates;
        }

        events.forEach(function (event) {
            eventDates(event).forEach(function (date) {
                var key = dateKey(date);
                if (!eventsByDate[key]) {
                    eventsByDate[key] = [];
                }
                eventsByDate[key].push(event);
            });
        });

        var currentMonthDates = Object.keys(eventsByDate).filter(function (key) {
            var date = parseDate(key);
            return date && date.getFullYear() === visibleMonth.getFullYear()
                && date.getMonth() === visibleMonth.getMonth();
        }).sort();
        if (!eventsByDate[dateKey(selectedDate)] && currentMonthDates.length) {
            selectedDate = parseDate(currentMonthDates[0]);
        }

        function clearChildren(element) {
            while (element.firstChild) {
                element.removeChild(element.firstChild);
            }
        }

        function formatLongDate(date) {
            var label = new Intl.DateTimeFormat('pt-PT', {
                weekday: 'long',
                day: 'numeric',
                month: 'long'
            }).format(date);
            return label.charAt(0).toLocaleUpperCase() + label.slice(1);
        }

        function renderSelectedDate() {
            var key = dateKey(selectedDate);
            var dayEvents = eventsByDate[key] || [];
            selectedDateHeading.textContent = formatLongDate(selectedDate);
            clearChildren(selectedHours);
            status.hidden = dayEvents.length === 0;
            editLink.hidden = dayEvents.length === 0;
            deleteLink.hidden = dayEvents.length === 0;

            if (!dayEvents.length) {
                selectedHours.textContent = 'Sem atendimento.';
                editLink.removeAttribute('href');
                deleteLink.removeAttribute('href');
                return;
            }

            selectedHours.textContent = dayEvents[0].description;
            var id = encodeURIComponent(dayEvents[0].id);
            editLink.href = zone.dataset.editUrlTemplate.replace('__ID__', id);
            deleteLink.dataset.confirmacao = dayEvents[0].confirmation;
            deleteLink.href = zone.dataset.deleteUrlTemplate.replace('__ID__', id);
        }

        function renderDaysList() {
            clearChildren(daysList);
            var keys = Object.keys(eventsByDate).filter(function (key) {
                var date = parseDate(key);
                return date && date.getFullYear() === visibleMonth.getFullYear()
                    && date.getMonth() === visibleMonth.getMonth();
            }).sort();

            noDaysMessage.hidden = keys.length !== 0;
            keys.forEach(function (key) {
                var row = document.createElement('li');
                var button = document.createElement('button');
                button.type = 'button';
                button.textContent = formatLongDate(parseDate(key));
                if (key === dateKey(selectedDate)) {
                    button.className = 'is-selected';
                    button.setAttribute('aria-current', 'date');
                }
                button.addEventListener('click', function () {
                    selectedDate = parseDate(key);
                    renderCalendar();
                });
                row.appendChild(button);
                daysList.appendChild(row);
            });
        }

        function renderCalendar() {
            clearChildren(daysGrid);
            var year = visibleMonth.getFullYear();
            var month = visibleMonth.getMonth();
            var firstWeekday = new Date(year, month, 1).getDay();
            var offset = (firstWeekday + 6) % 7;
            var daysInMonth = new Date(year, month + 1, 0).getDate();
            var monthLabel = new Intl.DateTimeFormat('pt-PT', { month: 'long', year: 'numeric' })
                .format(visibleMonth);
            monthHeading.textContent = monthLabel.charAt(0).toLocaleUpperCase() + monthLabel.slice(1);

            for (var blank = 0; blank < offset; blank += 1) {
                var spacer = document.createElement('span');
                spacer.className = 'lia-admin-schedule-day is-empty';
                spacer.setAttribute('aria-hidden', 'true');
                daysGrid.appendChild(spacer);
            }

            for (var day = 1; day <= daysInMonth; day += 1) {
                var date = new Date(year, month, day);
                var key = dateKey(date);
                var dayButton = document.createElement('button');
                dayButton.type = 'button';
                dayButton.className = 'lia-admin-schedule-day';
                dayButton.setAttribute('aria-label', formatLongDate(date));
                dayButton.textContent = String(day);
                if (eventsByDate[key]) {
                    dayButton.classList.add('is-open');
                    var openLabel = document.createElement('span');
                    openLabel.className = 'lia-admin-schedule-day-status';
                    openLabel.textContent = 'Aberto';
                    dayButton.appendChild(openLabel);
                }
                if (key === dateKey(selectedDate)) {
                    dayButton.classList.add('is-selected');
                    dayButton.setAttribute('aria-current', 'date');
                }
                dayButton.addEventListener('click', function (selectedDay) {
                    return function () {
                        selectedDate = selectedDay;
                        renderCalendar();
                    };
                }(date));
                daysGrid.appendChild(dayButton);
            }

            renderSelectedDate();
            renderDaysList();
        }

        document.getElementById('schedule-previous').addEventListener('click', function () {
            visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() - 1, 1);
            selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
            renderCalendar();
        });
        document.getElementById('schedule-next').addEventListener('click', function () {
            visibleMonth = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 1);
            selectedDate = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
            renderCalendar();
        });
        renderCalendar();

        jQuery(function ($) {
            var table = $('#disponibilidade').DataTable({
                order: [],
                columnDefs: [{ targets: 'no-sort', orderable: false }],
                initComplete: function () {
                    var search = document.querySelector('#disponibilidade_filter input');
                    if (search) {
                        search.setAttribute('placeholder', 'Pesquisar horários');
                        search.setAttribute('aria-label', 'Pesquisar horários');
                    }
                }
            });

            document.querySelector('.lia-admin-schedule-history').addEventListener('toggle', function () {
                if (this.open) {
                    table.columns.adjust().draw(false);
                }
            });
        });
    }());
</script>
@endsection
