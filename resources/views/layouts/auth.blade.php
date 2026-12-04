@props([
    'title' => null,
    'wide' => false,
    'fit' => false,
    'proportional' => false,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $fit ? 'min-h-screen min-h-[100dvh] sm:h-screen sm:h-[100dvh] sm:overflow-hidden' : 'min-h-full' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@hasSection('title')@yield('title') | {{ config('app.name') }}@elseif($title){{ $title }} | {{ config('app.name') }}@else{{ config('app.name') }}@endif</title>
    <meta name="description" content="Web-Based Student Individual Inventory Management System for the Guidance and Counseling Services of City College of Tagaytay.">
    <meta property="og:title" content="@hasSection('title')@yield('title') | {{ config('app.name') }}@elseif($title){{ $title }} | {{ config('app.name') }}@else{{ config('app.name') }}@endif">
    <meta property="og:description" content="Web-Based Student Individual Inventory Management System for the Guidance and Counseling Services of City College of Tagaytay.">
    <meta property="og:type" content="website">

    <!-- Preload Optimized Background Image -->
    <link rel="preload" as="image" href="{{ asset('images/bg.webp') }}" type="image/webp">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Scripts & Styles via Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased text-foreground {{ $fit ? 'min-h-screen min-h-[100dvh] sm:h-screen sm:h-[100dvh] sm:overflow-hidden' : 'min-h-screen min-h-[100dvh] overflow-x-clip' }} flex flex-col selection:bg-primary/20 relative">

    <!-- Full-page Campus Photo Background with Subtle Neutral Scrim -->
    <img
        src="{{ asset('images/bg.webp') }}"
        alt=""
        aria-hidden="true"
        class="fixed inset-0 -z-20 w-full h-full object-cover pointer-events-none"
    />
    <div aria-hidden="true" class="fixed inset-0 -z-10 bg-foreground/25 pointer-events-none"></div>

    <!-- Main Container -->
    <main id="main-content" class="w-full {{ $fit ? 'overflow-y-auto p-3 sm:p-6 lg:p-8' : 'px-3 py-2 sm:p-5 lg:p-6' }} flex-1 min-h-0 flex items-center justify-center">
        @if ($proportional)
            <div class="login-proportional-card bg-surface border border-border rounded-token-lg shadow-xl flex flex-col transition-all my-auto">
                {{ $slot }}
            </div>
        @else
            <!-- Card Shell -->
            <div class="w-full min-w-0 {{ $wide ? 'max-w-[720px]' : 'max-w-[460px]' }} mx-auto {{ $fit ? 'sm:max-h-full flex flex-col my-auto' : 'my-auto' }}">
                <div class="bg-surface border border-border rounded-token-lg shadow-xl transition-all {{ $wide ? 'p-3.5 sm:p-8 flex flex-col sm:min-h-[clamp(520px,78dvh,720px)] sm:max-h-full flex-1' : 'p-4 sm:p-7' }}">
                    {{ $slot }}
                </div>
            </div>
        @endif
    </main>

</body>
</html>
