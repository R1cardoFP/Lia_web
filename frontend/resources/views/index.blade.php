@extends('adminlte::master')

@section('adminlte_css_pre')
    <link rel="stylesheet" href="{{ url('/css/custom.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/boxicons@latest/css/boxicons.min.css">
    <style>
        .lia-toast-container {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 2000;
            max-width: 360px;
            pointer-events: none;
        }
        .lia-toast {
            pointer-events: auto;
            background: #161718;
            color: #ffffff;
            border-left: 4px solid #27a776;
            border-radius: 6px;
            padding: 12px 16px;
            margin-top: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-size: 14px;
            opacity: 0;
            transform: translateY(10px);
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .lia-toast.show {
            opacity: 1;
            transform: translateY(0);
        }
        .lia-toast.is-error {
            border-left-color: #dc3545;
        }
        .lia-toast a.lia-toast-action {
            color: #27a776;
            font-weight: 700;
            white-space: nowrap;
            font-size: 13px;
            text-decoration: none;
        }
        .lia-toast a.lia-toast-action:hover {
            color: #3ad098;
            text-decoration: underline;
        }
    </style>
@endsection

@section('body')
    <div class="lia-site">
        @include('layouts.navbar')
        @hasSection('pagina')
            {{-- Páginas com o design novo --}}
            <div class="lia-corpo">
                @yield('pagina')
            </div>
        @else
            {{-- Páginas que ainda têm o aspeto antigo --}}
            <div class="lia-antiga" id="conteudo">
                <div class="{{ config('adminlte.classes_content') ?: 'container' }}">
                    @yield('content')
                </div>
            </div>
        @endif
        @include('layouts.rodape')
    </div>
    <div id="lia-toast-container" class="lia-toast-container"></div>
@endsection

@section('adminlte_js')
    <script src="{{ url('/js/lia.js') }}"></script>
    <script>
        window.liaShowToast = function (message, type, showCartLink) {
            var container = document.getElementById('lia-toast-container');
            if (!container || !message) return;

            var toast = document.createElement('div');
            toast.className = 'lia-toast' + (type === 'error' ? ' is-error' : '');

            var textSpan = document.createElement('span');
            textSpan.textContent = message;
            toast.appendChild(textSpan);

            if (showCartLink) {
                var link = document.createElement('a');
                link.href = "{{ route('reserve.index') }}";
                link.className = 'lia-toast-action';
                link.textContent = 'Ver Carrinho';
                toast.appendChild(link);
            }

            container.appendChild(toast);
            requestAnimationFrame(function () {
                toast.classList.add('show');
            });

            setTimeout(function () {
                toast.classList.remove('show');
                setTimeout(function () {
                    if (toast.parentNode) toast.parentNode.removeChild(toast);
                }, 220);
            }, 3500);
        };

        window.liaUpdateCartBadge = function (count) {
            var badge = document.getElementById('navbar-cart-badge');
            if (!badge || typeof count !== 'number') return;
            badge.textContent = count;
            if (count > 0) {
                badge.classList.add('has-items');
            } else {
                badge.classList.remove('has-items');
            }
            badge.classList.add('cart-pulse');
            setTimeout(function () {
                badge.classList.remove('cart-pulse');
            }, 250);
        };

        $(document).on('submit', '.js-cart-form', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('button[type="submit"]');
            if ($btn.prop('disabled')) return;

            var originalHtml = $btn.html();
            $btn.prop('disabled', true);

            $.ajax({
                type: 'POST',
                url: $form.attr('action'),
                data: $form.serialize(),
                headers: { 'Accept': 'application/json' },
                success: function (response) {
                    if (typeof response.cart_count === 'number') {
                        window.liaUpdateCartBadge(response.cart_count);
                    }

                    var counterSelector = $form.data('counter');
                    var qtySelector = $form.data('qty-input');
                    if (counterSelector && typeof response.remaining === 'number') {
                        var livres = response.remaining;
                        var unidades = livres + (livres === 1 ? ' unidade' : ' unidades');
                        var texto = livres <= 0 ? 'Já tens todas no carrinho'
                            : ($form.data('has-dates') ? unidades + (livres === 1 ? ' disponível' : ' disponíveis') : 'Podes adicionar ' + unidades);
                        $(counterSelector).text(texto).toggleClass('is-esgotado', livres <= 0);
                        if (qtySelector) {
                            var $qty = $(qtySelector);
                            $qty.attr('max', response.remaining);
                            if (response.remaining <= 0) {
                                $qty.val(0).prop('disabled', true).trigger('lia:quantidade');
                                $btn.html(originalHtml).prop('disabled', true);
                                window.liaShowToast(response.message || 'Adicionado ao carrinho!', 'success', true);
                                return;
                            } else {
                                $qty.val(1).trigger('lia:quantidade');
                            }
                        }
                    }

                    if ($form.data('card-quick') && typeof response.remaining === 'number' && response.remaining <= 0) {
                        $btn.text('Esgotado').prop('disabled', true);
                    } else {
                        $btn.html(originalHtml).prop('disabled', false);
                    }

                    window.liaShowToast(response.message || 'Adicionado ao carrinho!', 'success', true);
                },
                error: function (xhr) {
                    $btn.html(originalHtml).prop('disabled', false);
                    if (xhr.status === 401) {
                        window.location.href = "{{ route('login') }}";
                        return;
                    }
                    var msg = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'Não foi possível adicionar ao carrinho.';
                    window.liaShowToast(msg, 'error', false);
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            @if (session('toast_success') || session('success'))
                window.liaShowToast(@json(session('toast_success') ?: session('success')), 'success', false);
            @endif
            @if (session('toast_error') || session('warning'))
                window.liaShowToast(@json(session('toast_error') ?: session('warning')), 'error', false);
            @endif
        });
    </script>
@stop
