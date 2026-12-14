@php
    $imagePath = ltrim((string) ($image ?? ''), '/');
    $imageExists = $imagePath !== '' && file_exists(public_path($imagePath));
    $imageClasses = $classes ?? 'card-img-top rounded-top';
    $imageStyle = $imageStyle ?? '';
    $placeholderStyle = $placeholderStyle ?? 'height: 180px;';
@endphp
@if ($imageExists)
    <img class="{{ $imageClasses }}" src="{{ url('/' . $imagePath) }}" alt="{{ $alt ?? '' }}" style="{{ $imageStyle }}" />
@else
    <div class="{{ $imageClasses }} d-flex align-items-center justify-content-center bg-light text-muted"
         style="{{ $placeholderStyle }}" role="img" aria-label="Imagem indisponivel">
        <i class="fas fa-camera fa-3x" aria-hidden="true"></i>
    </div>
@endif
