<script>
    (function () {
        var list = document.getElementById('lia-equipment-list');
        if (!list) {
            return;
        }

        var searchInput = document.getElementById('lia-equipment-search');
        var sortInput = document.getElementById('lia-equipment-sort');
        var searchUrl = list.dataset.searchUrl;
        var unitUrlTemplate = list.dataset.unitUrlTemplate;
        var stateId = Number(list.dataset.stateId);
        var stateLabel = list.dataset.stateLabel;
        var emptyMessage = list.dataset.emptyMessage;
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

        function createUnitRow(unit) {
            var row = document.createElement('div');
            row.className = 'lia-admin-equipment-unit';
            appendText(row, 'strong', '', unit.liaCode);
            appendText(row, 'span', '', unit.ipvcReference);

            var badgeClass = stateId === 1
                ? 'badge badge-success'
                : (stateId === 2 ? 'badge badge-secondary' : 'badge badge-warning');
            appendText(row, 'span', badgeClass, stateId === 4 ? stateLabel : (unit.stateDescription || stateLabel));

            var link = appendText(row, 'a', 'btn lia-btn-neutro lia-btn-lista', list.dataset.unitLinkText);
            link.href = unitUrlTemplate.replace('__UNIT_ID__', encodeURIComponent(String(unit.id)));
            return row;
        }

        function createEquipmentCard(group) {
            var item = group.item;
            var card = document.createElement('article');
            card.className = 'lia-admin-equipment-card';

            var detailsId = 'lia-equipment-units-' + stateId + '-' + item.id;
            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'lia-admin-equipment-toggle';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-controls', detailsId);

            var photo = document.createElement('span');
            photo.className = 'lia-admin-equipment-photo';
            if (item.image) {
                var image = document.createElement('img');
                image.src = new URL('/' + String(item.image).replace(/^\/+/, ''), window.location.origin).href;
                image.alt = item.name == null ? '' : String(item.name);
                image.loading = 'lazy';
                photo.appendChild(image);
            } else {
                appendText(photo, 'span', '', 'Sem fotografia');
            }
            toggle.appendChild(photo);

            var summary = document.createElement('span');
            summary.className = 'lia-admin-equipment-summary';
            appendText(summary, 'strong', '', item.name);
            if (item.category) {
                appendText(summary, 'small', '', item.category);
            }
            toggle.appendChild(summary);

            appendText(
                toggle,
                'span',
                'lia-admin-equipment-price',
                priceFormatter.format(Number(item.priceDay)) + ' € / dia'
            );
            appendText(
                toggle,
                'span',
                'lia-admin-equipment-count',
                group.units.length + (group.units.length === 1 ? ' unidade' : ' unidades')
            );
            appendText(toggle, 'span', 'lia-admin-equipment-chevron', '');

            var details = document.createElement('div');
            details.id = detailsId;
            details.className = 'lia-admin-equipment-units';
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
                console.error('A resposta da pesquisa de equipamentos não tem o formato esperado.');
                return;
            }

            clearList();
            if (results.length === 0) {
                appendText(list, 'p', 'lia-admin-equipment-empty', emptyMessage);
                return;
            }

            var groupsById = new Map();
            results.forEach(function (unit) {
                var key = String(unit.item.id);
                if (!groupsById.has(key)) {
                    groupsById.set(key, { item: unit.item, units: [] });
                }
                groupsById.get(key).units.push(unit);
            });

            groupsById.forEach(function (group) {
                list.appendChild(createEquipmentCard(group));
            });
        }

        list.addEventListener('click', function (event) {
            var toggle = event.target.closest('.lia-admin-equipment-toggle');
            if (!toggle) {
                return;
            }

            var expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', String(!expanded));
            document.getElementById(toggle.getAttribute('aria-controls')).hidden = expanded;
        });

        function loadEquipment() {
            $.ajax({
                type: 'GET',
                url: searchUrl,
                dataType: 'json',
                data: {
                    search: searchInput.value.trim(),
                    sort: sortInput.value
                },
                success: renderResults,
                error: function (xhr, status, error) {
                    console.error('Erro na pesquisa de equipamentos:', status, error);
                }
            });
        }

        $.ajaxSetup({
            headers: {
                'csrftoken': '{{ csrf_token() }}'
            }
        });

        searchInput.addEventListener('input', loadEquipment);
        sortInput.addEventListener('change', loadEquipment);
    }());
</script>
