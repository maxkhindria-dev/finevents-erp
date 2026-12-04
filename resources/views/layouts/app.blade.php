<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Home') · FinEvents ERP</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    @stack('scripts')
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-xl navbar-dark fe-navbar" aria-label="Main navigation">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="{{ url('/') }}">
                Fin<span class="fe-brand-mark">Events</span> ERP
            </a>
            @unless (app()->isProduction())
                <span class="badge fe-env-badge me-2">{{ strtoupper(app()->environment()) }}</span>
            @endunless
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                    aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNav">
                @auth
                    <ul class="navbar-nav me-auto">
                        <li class="nav-item"><a class="nav-link" href="{{ route('clients.index') }}">Clients</a></li>
                        <li class="nav-item"><a class="nav-link" href="{{ route('contacts.index') }}">Contacts</a></li>
                        <li class="nav-item"><a class="nav-link" href="{{ route('deals.index') }}">Deals</a></li>
                        <li class="nav-item"><a class="nav-link" href="{{ route('projects.index') }}">Projects</a></li>
                        @can('viewAny', \App\Models\Person::class)
                            <li class="nav-item"><a class="nav-link" href="{{ route('people.index') }}">People</a></li>
                            <li class="nav-item"><a class="nav-link" href="{{ route('organisation') }}">Organisation</a></li>
                        @endcan
                        @can('viewAny', \App\Models\AuditEvent::class)
                            <li class="nav-item"><a class="nav-link" href="{{ route('audit-log.index') }}">Audit log</a></li>
                        @endcan
                        @can('viewAny', \App\Models\AccessReview::class)
                            <li class="nav-item"><a class="nav-link" href="{{ route('access-review.index') }}">Access review</a></li>
                        @endcan
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle fe-nav-later" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Coming later</a>
                            <ul class="dropdown-menu">
                                @foreach (config('finevents.modules') as $module)
                                    <li>
                                        <span class="dropdown-item-text text-nowrap" title="{{ $module['phase'] ? 'Arrives in Phase '.$module['phase'] : 'Planned after v1' }}">
                                            {{ $module['label'] }} <span class="text-muted small">{{ $module['phase'] ? 'Arrives in Phase '.$module['phase'] : 'after v1' }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    </ul>
                    <div class="d-flex align-items-center ms-auto gap-3">
                        <span class="navbar-text text-white small text-nowrap">{{ auth()->user()->full_name }}</span>
                        <form method="POST" action="{{ route('sign-out') }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-light text-nowrap">Sign out</button>
                        </form>
                    </div>
                @endauth
            </div>
        </div>
    </nav>

    @auth
        @if (auth()->user()->is_break_glass)
            <div class="alert alert-danger rounded-0 mb-0 text-center fw-bold" role="alert">
                Break-glass session. The Owner has been alerted, every action is logged, and this session ends within an hour.
            </div>
        @endif
    @endauth

    <main class="container py-4">
        @if (session('status'))
            <div class="alert alert-info" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
</body>
</html>
