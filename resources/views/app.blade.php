<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="application-name" content="SHMRI Store">
    <meta name="description" content="الشمري للبلاستيك — منتجات البلاستيك والورقيات ومواد التعبئة والتغليف في السعودية.">
    <meta property="og:site_name" content="الشمري للبلاستيك">
    <meta property="og:locale" content="ar_SA">
    <meta name="robots" content="index, follow">
    <link rel="icon" type="image/svg+xml" href="/brand/al-shamri-symbol-v2.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title inertia>{{ config('app.name', 'SHMRI Store') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @inertiaHead
</head>
<body class="antialiased">
    @inertia
</body>
</html>
