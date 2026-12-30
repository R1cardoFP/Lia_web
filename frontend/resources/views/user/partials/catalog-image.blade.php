{{-- Fotografia do equipamento ou kit, com ícone quando não existe. Usa: image, alt, classes --}}
@php
    $imagePath = ltrim((string) ($image ?? ''), '/');
    $imageExists = $imagePath !== '' && is_file(public_path($imagePath));
@endphp
<span class="lia-foto {{ $classes ?? '' }}">
    @if ($imageExists)
        <img src="{{ url('/' . $imagePath) }}" alt="{{ $alt ?? '' }}">
    @else
        <span class="lia-foto-vazia">
            <i class="fas fa-camera" aria-hidden="true"></i>
            Sem fotografia
        </span>
    @endif
</span>
