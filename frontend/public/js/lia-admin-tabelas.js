/* Tradução das tabelas DataTables da administração. É carregada uma vez no layout e vale para todas. */
(function ($) {
    if (!$ || !$.fn.dataTable) {
        return;
    }

    $.extend(true, $.fn.dataTable.defaults, {
        language: {
            emptyTable: 'Não há dados para mostrar.',
            info: 'A mostrar _START_ a _END_ de _TOTAL_ registos',
            infoEmpty: 'Sem registos',
            infoFiltered: '(filtrados de _MAX_ no total)',
            lengthMenu: 'Mostrar _MENU_ registos',
            loadingRecords: 'A carregar...',
            processing: 'A processar...',
            search: 'Pesquisar:',
            thousands: '.',
            zeroRecords: 'Nenhum resultado encontrado.',
            paginate: {
                first: 'Primeira',
                last: 'Última',
                next: 'Seguinte',
                previous: 'Anterior'
            },
            aria: {
                sortAscending: ': ordenar por ordem crescente',
                sortDescending: ': ordenar por ordem decrescente'
            }
        }
    });
}(window.jQuery));
