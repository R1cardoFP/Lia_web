<script>
    (function () {
        var list = document.getElementById('list-item');
        if (!list) {
            return;
        }

        var emptyMessage = document.getElementById('lia-admin-space-no-items');
        var searchUrl = @json(route('itens.search'));
        var requests = new WeakMap();

        function makeRow() {
            var row = document.createElement('li');
            row.className = 'lia-admin-space-item-row';

            var search = document.createElement('div');
            search.className = 'lia-admin-space-item-search';
            var searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'form-control lia-admin-space-search';
            searchInput.placeholder = 'Pesquisar equipamento...';
            searchInput.autocomplete = 'off';
            searchInput.setAttribute('aria-label', 'Pesquisar equipamento');

            var itemValue = document.createElement('input');
            itemValue.type = 'hidden';
            itemValue.name = 'itens[]';

            var results = document.createElement('div');
            results.className = 'dropdown-menu lia-admin-space-search-results';
            results.setAttribute('role', 'listbox');
            results.hidden = true;

            search.appendChild(searchInput);
            search.appendChild(itemValue);
            search.appendChild(results);

            var code = document.createElement('div');
            code.className = 'lia-admin-space-item-code';
            var codeInput = document.createElement('input');
            codeInput.type = 'text';
            codeInput.className = 'form-control';
            codeInput.name = 'lia_codes[]';
            codeInput.placeholder = 'Código LIA';
            codeInput.readOnly = true;
            codeInput.setAttribute('aria-label', 'Código LIA do equipamento');
            code.appendChild(codeInput);

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-outline-danger';
            remove.setAttribute('data-remove-equipment', '');
            remove.textContent = 'Remover';

            row.appendChild(search);
            row.appendChild(code);
            row.appendChild(remove);
            return row;
        }

        function addRow() {
            list.appendChild(makeRow());
            emptyMessage.hidden = true;
            list.lastElementChild.querySelector('.lia-admin-space-search').focus();
        }

        function renderResults(container, results) {
            while (container.firstChild) {
                container.removeChild(container.firstChild);
            }
            if (!results.length) {
                var empty = document.createElement('p');
                empty.className = 'lia-admin-space-search-empty';
                empty.textContent = 'Nenhum equipamento encontrado.';
                container.appendChild(empty);
                container.hidden = false;
                container.classList.add('show');
                return;
            }

            results.forEach(function (result) {
                var option = document.createElement('button');
                option.type = 'button';
                option.className = 'dropdown-item';
                option.setAttribute('role', 'option');
                option.dataset.displayName = (result.type === 'kit' ? 'Kit: ' : 'Equipamento: ') + result.name;
                option.dataset.description = (result.type === 'kit' ? 'Kit: ' : 'Item: ') + result.name;
                option.dataset.liaCode = result.lia_code || '';
                option.textContent = option.dataset.displayName + (result.lia_code ? ' · ' + result.lia_code : '');
                container.appendChild(option);
            });
            container.hidden = false;
            container.classList.add('show');
        }

        function searchEquipment(input) {
            var row = input.closest('li');
            var hiddenValue = row.querySelector('input[name="itens[]"]');
            var codeInput = row.querySelector('input[name="lia_codes[]"]');
            var results = row.querySelector('.lia-admin-space-search-results');
            hiddenValue.value = '';
            codeInput.value = '';
            results.hidden = true;
            results.classList.remove('show');

            var previousRequest = requests.get(input);
            if (previousRequest) {
                previousRequest.abort();
            }
            var request = new AbortController();
            requests.set(input, request);
            fetch(searchUrl + '?search=' + encodeURIComponent(input.value), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                signal: request.signal
            }).then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok) {
                        throw new Error(data.message || 'Não foi possível pesquisar equipamentos.');
                    }
                    if (!Array.isArray(data)) {
                        throw new Error('A resposta da pesquisa não tem o formato esperado.');
                    }
                    return data;
                });
            }).then(function (data) {
                if (requests.get(input) === request) {
                    renderResults(results, data);
                }
            }).catch(function (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                if (requests.get(input) === request) {
                    renderResults(results, []);
                    results.firstElementChild.textContent = 'Erro na pesquisa. Tente novamente.';
                }
                console.error('Erro na pesquisa de equipamentos:', error);
            });
        }

        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-add-equipment]')) {
                addRow();
                return;
            }

            var removeButton = event.target.closest('[data-remove-equipment]');
            if (removeButton) {
                removeButton.closest('li').remove();
                emptyMessage.hidden = list.querySelector('li') !== null;
                return;
            }

            var option = event.target.closest('.lia-admin-space-search-results .dropdown-item');
            if (option) {
                var row = option.closest('li');
                row.querySelector('.lia-admin-space-search').value = option.dataset.displayName;
                row.querySelector('input[name="itens[]"]').value = option.dataset.description;
                row.querySelector('input[name="lia_codes[]"]').value = option.dataset.liaCode;
                row.querySelector('.lia-admin-space-search-results').hidden = true;
                row.querySelector('.lia-admin-space-search-results').classList.remove('show');
                return;
            }

            if (!event.target.closest('.lia-admin-space-item-search')) {
                list.querySelectorAll('.lia-admin-space-search-results').forEach(function (results) {
                    results.hidden = true;
                    results.classList.remove('show');
                });
            }
        });

        document.addEventListener('input', function (event) {
            if (event.target.matches('.lia-admin-space-search')) {
                searchEquipment(event.target);
            }
        });
    }());
</script>
