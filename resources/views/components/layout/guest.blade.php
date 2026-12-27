@props(['title', 'wide' => false])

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

    <main @class(['mx-auto px-5 pb-16', 'max-w-sm pt-[14vh]' => ! $wide, 'max-w-2xl pt-10' => $wide])>
        {{ $slot }}
    </main>
</body>
</html>
