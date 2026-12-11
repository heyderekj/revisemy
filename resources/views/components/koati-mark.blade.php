{{-- Koati's four-tile mark (gokoati.com), for naming the sibling product. Its gradients are Koati's brand, kept as drawn. --}}
@php($id = 'koati-'.\Illuminate\Support\Str::random(6))
<svg {{ $attributes->merge(['viewBox' => '-8 -8 616 616', 'aria-hidden' => 'true', 'focusable' => 'false']) }} xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="{{ $id }}-0" x1="0" y1="0.5" x2="1" y2="0.5"><stop offset="0" stop-color="#1FDB63"/><stop offset="1" stop-color="#45E2BE"/></linearGradient>
        <linearGradient id="{{ $id }}-1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#5A86FF"/><stop offset="1" stop-color="#2BB8FF"/></linearGradient>
        <linearGradient id="{{ $id }}-2" x1="0.5" y1="0" x2="0.5" y2="1"><stop offset="0" stop-color="#F23FA8"/><stop offset="1" stop-color="#F96B86"/></linearGradient>
        <linearGradient id="{{ $id }}-3" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F7943A"/><stop offset="1" stop-color="#F3D11E"/></linearGradient>
    </defs>
    <path d="M64 0H228C276 0 292 16 292 64V228C292 276 276 292 228 292H64C16 292 0 276 0 228V64C0 16 16 0 64 0Z" fill="url(#{{ $id }}-0)"/>
    <path d="M372 0H540C584 0 600 16 600 60V68A224 224 0 0 1 376 292H372C324 292 308 276 308 228V64C308 16 324 0 372 0Z" fill="url(#{{ $id }}-1)"/>
    <path d="M64 308H228C276 308 292 324 292 372V536C292 584 276 600 228 600H64C16 600 0 584 0 536V372C0 324 16 308 64 308Z" fill="url(#{{ $id }}-2)"/>
    <path d="M376 308A224 224 0 0 1 600 532V540C600 584 584 600 540 600H372C324 600 308 584 308 536V372C308 324 324 308 372 308Z" fill="url(#{{ $id }}-3)"/>
</svg>
