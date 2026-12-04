<!DOCTYPE html>
<html lang="de" translate="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <meta name="google" content="notranslate">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Vite übernimmt diese Nonce für im Entwicklungsmodus injizierte Styles. --}}
    <meta property="csp-nonce" nonce="{{ $cspNonce ?? '' }}">

    <title>@yield('title', '') :: {{ config('app.name', 'Pfarrplaner') }}</title>

    {!! app(\Tightenco\Ziggy\BladeRouteGenerator::class)->generate(null, $cspNonce ?? '') !!}
    @vite('resources/js/inertia-app.js')
    @inertiaHead
    <!-- favicons -->
    @yield('styles', '')

    <link rel="apple-touch-icon" sizes="180x180" href="/img/favicons/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/img/favicons/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/img/favicons/favicon-16x16.png">
    <link rel="manifest" href="/img/favicons/site.webmanifest">
    <link rel="mask-icon" href="/img/favicons/safari-pinned-tab.svg" color="#5bbad5">
    <link rel="shortcut icon" href="/img/favicons/favicon.ico">
    <meta name="msapplication-TileColor" content="#da532c">
    <meta name="msapplication-config" content="/img/favicons/browserconfig.xml">
    <meta name="theme-color" content="#ffffff">
</head>
<body class="notranslate hold-transition layout-fixed sidebar-expand-lg sidebar-mini sidebar-collapse bg-body-tertiary">
    @inertia
    <!-- ./wrapper -->

    <!-- REQUIRED SCRIPTS -->

    <!-- jQuery -->
    <script nonce="{{ $cspNonce ?? '' }}">
        @auth
        window.Laravel = {{ Illuminate\Support\Js::from([
            'csrfToken' => csrf_token(),
        ]) }};
        @endauth
        @guest
        window.Laravel = {};
        @endguest

        window.Laravel.loggedIn = {{ Illuminate\Support\Js::from(!Auth::guest()) }};
        window.Laravel.timeout = {{ config('session.lifetime') * 60000 - 30000 }};
        window.Laravel.expires = new Date('{!! \Carbon\Carbon::now()->addMinutes((int) config('session.lifetime'))->toIso8601String() !!}');
        @auth
        window.Laravel.permissions = {{ Illuminate\Support\Js::from(Auth::user()->getAllPermissions()->pluck('name')) }};
        @endauth
        @guest
        window.Laravel.permissions = [];
        @endguest

        window.Laravel.assetUrl = '{{ asset('') }}';
        window.Laravel.realtime = {{ Illuminate\Support\Js::from([
            'key' => config('broadcasting.connections.pusher.key'),
            'cluster' => config('broadcasting.connections.pusher.options.cluster') ?: 'mt1',
            'host' => request()->getHost(),
            'port' => (int) config('broadcasting.connections.pusher.options.client_port'),
            'scheme' => config('broadcasting.connections.pusher.scheme'),
        ]) }};
    </script>
    <!-- other libraries -->
    @yield('scripts')
</body>
</html>
