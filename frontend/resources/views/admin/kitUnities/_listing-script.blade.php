<script>
    (function () {
        var list = document.getElementById('lia-kit-list');
        if (!list) {
            return;
        }

        var searchInput = document.getElementById('lia-kit-search');
        var sortInput = document.getElementById('lia-kit-sort');
        var searchUrl = list.dataset.searchUrl;
        var unitUrlTemplate = list.dataset.unitUrlTemplate;
        var stateId = Number(list.dataset.stateId);
        var stateLabel = list.dataset.stateLabel;
        var stateBadge = list.dataset.stateBadge;
        var emptyMessage = list.dataset.emptyMessage;
        var errorMessage = list.dataset.errorMessage;
        var activeRequest = null;
        var priceFormatter = new Intl.NumberFormat('pt-PT', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

        function appendText(parent, tagName, className, value) {
            var element = document.createElement(tagName);
            if (className) {
                element.className = className;
            }
            element.textContent = value == null ? '' : String(value);
            parent.appendChild(element);
            return element;
        }

        function clearList() {
            while (list.firstChild) {
                list.removeChild(list.firstChild);
            }
        }

        function showError() {
            clearList();
            appendText(list, 'p', 'lia-admin-kit-empty lia-admin-equipment-empty lia-admin-kit-error', errorMessage);
        }

        function createUnitRow(unit) {
            var row = document.createElement('div');
            row.className = 'lia-admin-kit-unit lia-admin-equipment-unit';
            appendText(row, 'strong', '', unit.liaCode);
            appendText(row, 'span', '', unit.ipvcReference);
            appendText(row, 'span', 'badge ' + stateBadge, stateLabel);

            var link = appendText(row, 'a', 'btn lia-btn-neutro lia-btn-lista', list.dataset.unitLinkText);
            link.href = unitUrlTemplate.replace('__UNIT_ID__', encodeURIComponent(String(unit.id)));
            return row;
        }

        function createKitCard(group) {
            var kit = group.kit;
            var card = document.createElement('article');
            card.className = 'lia-admin-kit-card lia-admin-equipment-card';

            var detailsId = 'lia-kit-units-' + stateId + '-' + kit.id;
            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'lia-admin-kit-toggle lia-admin-equipment-toggle';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-controls', detailsId);

            var photo = document.createElement('span');
            photo.className = 'lia-admin-equipment-photo';
            if (kit.imageUrl) {
                var image = document.createElement('img');
                image.src = kit.imageUrl;
                image.alt = kit.name == null ? '' : String(kit.name);
                image.loading = 'lazy';
                photo.appendChild(image);
            } else {
                appendText(photo, 'span', '', 'Sem fotografia');
            }
            toggle.appendChild(photo);

            var summary = document.createElement('span');
            summary.className = 'lia-admin-kit-summary lia-admin-equipment-summary';
            appendText(summary, 'strong', '', kit.name);
            if (kit.description) {
                appendText(summary, 'small', '', kit.description);
            }
            toggle.appendChild(summary);

            appendText(
                toggle,
                'span',
                'lia-admin-kit-price lia-admin-equipment-price',
                priceFormatter.format(Number(kit.priceDay)) + ' € / dia'
            );
            appendText(
                toggle,
                'span',
                'lia-admin-kit-count lia-admin-equipment-count',
                group.units.length + (group.units.length === 1 ? ' unidade' : ' unidades')
            );
            appendText(toggle, 'span', 'lia-admin-equipment-chevron', '');

            var details = document.createElement('div');
            details.id = detailsId;
            details.className = 'lia-admin-kit-units lia-admin-equipment-units';
            details.hidden = true;
            group.units.forEach(function (unit) {
                details.appendChild(createUnitRow(unit));
            });

            card.appendChild(toggle);
            card.appendChild(details);
            return card;
        }

        function renderResults(results) {
            if (!Array.isArray(results)) {
                console.error('A resposta da pesquisa de kits não tem o formato esperado.');
                showError();
                return;
            }

            clearList();
            if (results.length === 0) {
                appendText(list, 'p', 'lia-admin-kit-empty lia-admin-equipment-empty', emptyMessage);
                return;
            }

            var groupsById = new Map();
            results.forEach(function (unit) {
                var key = String(unit.kit.id);
                if (!groupsById.has(key)) {
                    groupsById.set(key, { kit: unit.kit, units: [] });
                }
                groupsById.get(key).units.push(unit);
            });

            groupsById.forEach(function (group) {
                list.appendChild(createKitCard(group));
            });
        }

        list.addEventListener('click', function (event) {
            var toggle = event.target.closest('.lia-admin-kit-toggle');
            if (!toggle) {
                return;
            }

            var expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', String(!expanded));
            document.getElementById(toggle.getAttribute('aria-controls')).hidden = expanded;
        });

        function loadKits() {
            if (activeRequest) {
                activeRequest.abort();
            }
            activeRequest = $.ajax({
                type: 'GET',
                url: searchUrl,
                dataType: 'json',
                data: {
                    search: searchInput.value.trim(),
                    sort: sortInput.value
                },
                success: renderResults,
                error: function (xhr, status, error) {
                    if (status === 'abort') {
                        return;
                    }
                    console.error('Erro na pesquisa de kits:', status, error);
                    showError();
                }
            });
        }

        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });

        searchInput.addEventListener('input', loadKits);
        sortInput.addEventListener('change', loadKits);
    }());
</script>
