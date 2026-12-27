@props(['title', 'back' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>document.documentElement.classList.add('js')</script>

    <title>{{ $title }} | {{ config('garage.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=barlow:400,500,600|barlow-semi-condensed:600" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="hazard h-2"></div>

    <header class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3 px-5 pt-6">
        <a href="{{ route('portal.home') }}"><x-brand /></a>

        <form method="POST" action="{{ route('portal.sign-out') }}">
            @csrf
            <button class="link cursor-pointer text-[0.9375rem]">Sign out</button>
        </form>
    </header>

    <main class="mx-auto max-w-3xl px-5 pt-6 pb-16">
        @if ($back)
            <p class="mb-1 text-sm"><a href="{{ route('portal.home') }}" class="link">Back to your account</a></p>
        @endif

        <h1 class="text-3xl leading-tight">{{ $heading ?? $title }}</h1>

        @if (session('status'))
            <p class="mt-4 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]" role="status">{{ session('status') }}</p>
        @endif

        <div class="mt-6">{{ $slot }}</div>

        @if (config('garage.phone'))
            <p class="mt-10 text-sm text-ink-soft">Questions? Call {{ config('garage.name') }} on <a href="tel:{{ config('garage.phone') }}" class="link">{{ config('garage.phone') }}</a>.</p>
        @endif
    </main>
</body>
</html>
