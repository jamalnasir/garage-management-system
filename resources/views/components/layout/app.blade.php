@props(['title'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>document.documentElement.classList.add('js')</script>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title }} | {{ config('garage.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=barlow:400,500,600|barlow-semi-condensed:600" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="bg-ink text-white" data-site-header>
        <div class="flex items-center justify-between gap-4 px-4 pt-3 sm:px-8">
            <a href="{{ route('home') }}" class="font-display text-xl font-semibold tracking-wide">
                {{ config('garage.name') }}
            </a>

            <div class="flex items-center gap-4 text-sm">
                <span class="hidden text-white/60 md:inline">{{ auth()->user()->name }}, {{ auth()->user()->role->label() }}</span>
                @can('manage-staff')
                    <a href="{{ route('settings.edit') }}" @class(['hidden hover:text-white sm:inline', 'text-white' => request()->routeIs('settings.*'), 'text-white/80' => ! request()->routeIs('settings.*')])>Settings</a>
                @endcan
                <a href="{{ route('password.edit') }}" class="hidden text-white/80 hover:text-white sm:inline">Password</a>
                <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                    @csrf
                    <button class="cursor-pointer text-white/80 hover:text-white">Sign out</button>
                </form>
                <button type="button" class="menu-toggle cursor-pointer rounded-md border border-white/25 px-3 py-1.5 font-medium sm:hidden" aria-expanded="false" aria-controls="main-nav" data-menu-toggle>Menu</button>
            </div>
        </div>

        <nav id="main-nav" class="main-nav px-2.5 py-2.5 sm:px-6" aria-label="Main">
            @can('manage-records')
                <x-layout.nav-link route="home" :active="request()->routeIs('home')">Today</x-layout.nav-link>
            @endcan
            <x-layout.nav-link route="board" :active="request()->routeIs('board')">Board</x-layout.nav-link>
            <x-layout.nav-link route="job-cards.index" :active="request()->routeIs('job-cards.*', 'items.*') && ! request()->routeIs('job-cards.invoice.*')">Job cards</x-layout.nav-link>

            @can('manage-records')
                <x-layout.nav-link route="appointments.index" :active="request()->routeIs('appointments.*', 'service-due.*', 'booking-requests.*')">
                    Appointments
                    @if ($bookingRequestCount > 0)
                        <span class="ml-1 rounded bg-hivis px-1.5 text-xs font-semibold text-ink" title="{{ $bookingRequestCount }} booking {{ Str::plural('request', $bookingRequestCount) }} waiting">{{ $bookingRequestCount }}</span>
                    @endif
                </x-layout.nav-link>
                <x-layout.nav-group label="Customers" :badge="$openComplaintCount" :active="request()->routeIs('customers.*', 'vehicles.*', 'fleets.*', 'insurers.*', 'contracts.*', 'contract-plans.*', 'complaints.*', 'warranty.*')">
                    <x-layout.nav-item route="customers.index" :active="request()->routeIs('customers.*', 'vehicles.*')" hint="People and their vehicles">Customers</x-layout.nav-item>
                    <x-layout.nav-item route="fleets.index" :active="request()->routeIs('fleets.*')" hint="Company accounts">Fleets</x-layout.nav-item>
                    <x-layout.nav-item route="insurers.index" :active="request()->routeIs('insurers.*')" hint="Insurance companies and claims">Insurers</x-layout.nav-item>
                    <x-layout.nav-item route="contracts.index" :active="request()->routeIs('contracts.*', 'contract-plans.*')" hint="Prepaid maintenance plans">Contracts</x-layout.nav-item>
                    <x-layout.nav-item route="warranty.index" :active="request()->routeIs('warranty.*')" hint="Work that came back">Warranty</x-layout.nav-item>
                    <x-layout.nav-item route="complaints.index" :active="request()->routeIs('complaints.*')" hint="What customers were unhappy about">
                        Complaints
                        @if ($openComplaintCount > 0)
                            <span class="rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $openComplaintCount }} open</span>
                        @endif
                    </x-layout.nav-item>
                </x-layout.nav-group>

                <x-layout.nav-group label="Workshop" :badge="$equipmentDueCount" :active="request()->routeIs('planner', 'bays.*', 'equipment.*', 'technicians.*', 'attendance.*')">
                    <x-layout.nav-item route="planner" :active="request()->routeIs('planner')" hint="How full each day is">Planner</x-layout.nav-item>
                    <x-layout.nav-item route="bays.index" :active="request()->routeIs('bays.*')" hint="Lifts and work spaces">Bays</x-layout.nav-item>
                    <x-layout.nav-item route="technicians.index" :active="request()->routeIs('technicians.*')" hint="Hours, output and timesheets">Technicians</x-layout.nav-item>
                    <x-layout.nav-item route="attendance.index" :active="request()->routeIs('attendance.*')" hint="Who is in today">Attendance</x-layout.nav-item>
                    <x-layout.nav-item route="equipment.index" :active="request()->routeIs('equipment.*')" hint="Service and calibration dates">
                        Equipment
                        @if ($equipmentDueCount > 0)
                            <span class="rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $equipmentDueCount }} due</span>
                        @endif
                    </x-layout.nav-item>
                </x-layout.nav-group>

            @endcan

            @can('manage-stock')
                <x-layout.nav-group label="Stock" :badge="$lowStockCount" :active="request()->routeIs('parts.*', 'stock-count.*', 'purchase-orders.*', 'purchases.*', 'suppliers.*')">
                    <x-layout.nav-item route="parts.index" :active="request()->routeIs('parts.*')" hint="What is on the shelf">
                        Parts
                        @if ($lowStockCount > 0)
                            <span class="rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $lowStockCount }} low</span>
                        @endif
                    </x-layout.nav-item>
                    <x-layout.nav-item route="stock-count.edit" :active="request()->routeIs('stock-count.*')" hint="Check shelves against records">Stock count</x-layout.nav-item>
                    <x-layout.nav-item route="purchase-orders.index" :active="request()->routeIs('purchase-orders.*')" hint="Parts asked for from suppliers">Orders</x-layout.nav-item>
                    <x-layout.nav-item route="purchases.index" :active="request()->routeIs('purchases.*')" hint="Parts received and bills to pay">Deliveries</x-layout.nav-item>
                    <x-layout.nav-item route="suppliers.index" :active="request()->routeIs('suppliers.*')" hint="Who the garage buys from">Suppliers</x-layout.nav-item>
                </x-layout.nav-group>

            @endcan

            @can('manage-records')
                <x-layout.nav-group label="Money" :active="request()->routeIs('invoices.*', 'job-cards.invoice.*', 'expenses.*', 'cash.*', 'reports', 'reports.tax')">
                    <x-layout.nav-item route="invoices.index" :active="request()->routeIs('invoices.*', 'job-cards.invoice.*')" hint="Bills and what is owed">Invoices</x-layout.nav-item>
                    <x-layout.nav-item route="expenses.index" :active="request()->routeIs('expenses.*')" hint="Rent, wages and other costs">Expenses</x-layout.nav-item>
                    <x-layout.nav-item route="cash.index" :active="request()->routeIs('cash.*')" hint="The cash tin">Petty cash</x-layout.nav-item>
                    @can('view-reports')
                        <x-layout.nav-item route="reports" :active="request()->routeIs('reports', 'reports.tax')" hint="Sales, profit and tax">Reports</x-layout.nav-item>
                    @endcan
                </x-layout.nav-group>

                <x-layout.nav-group label="Set up" :active="request()->routeIs('services.*', 'packages.*', 'catalogue.*', 'staff.*', 'audit.*', 'backups.*')">
                    <x-layout.nav-item route="services.index" :active="request()->routeIs('services.*')" hint="Price list of common jobs">Services</x-layout.nav-item>
                    <x-layout.nav-item route="packages.index" :active="request()->routeIs('packages.*')" hint="Services sold as one price">Packages</x-layout.nav-item>
                    <x-layout.nav-item route="catalogue.index" :active="request()->routeIs('catalogue.*')" hint="Makes and models">Vehicle list</x-layout.nav-item>
                    @can('manage-staff')
                        <x-layout.nav-item route="staff.index" :active="request()->routeIs('staff.*')" hint="Accounts and roles">Staff</x-layout.nav-item>
                        <x-layout.nav-item route="audit.index" :active="request()->routeIs('audit.*')" hint="Who changed what">Audit log</x-layout.nav-item>
                        <x-layout.nav-item route="backups.index" :active="request()->routeIs('backups.*')" hint="Copies of the data">Backups</x-layout.nav-item>
                    @endcan
                </x-layout.nav-group>
            @endcan

            <div class="nav-account sm:hidden">
                <p class="px-2.5 pt-1 pb-1 text-sm text-white/60">{{ auth()->user()->name }}, {{ auth()->user()->role->label() }}</p>
                @can('manage-staff')
                    <x-layout.nav-link route="settings.edit" :active="request()->routeIs('settings.*')">Settings</x-layout.nav-link>
                @endcan
                <x-layout.nav-link route="password.edit" :active="request()->routeIs('password.*')">Password</x-layout.nav-link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full cursor-pointer rounded-md px-2.5 py-2 text-left text-[0.9375rem] font-medium text-white/70 hover:bg-white/6 hover:text-white">Sign out</button>
                </form>
            </div>
        </nav>
    </header>

    <main class="px-4 py-6 sm:px-8 lg:py-8">
        <header class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div class="min-w-0">
                @isset($back)
                    <div class="mb-1 text-sm text-ink-soft">{{ $back }}</div>
                @endisset
                <h1 class="text-3xl leading-tight">{{ $heading ?? $title }}</h1>
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>

        @if (session('status'))
            <p class="mb-5 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]" role="status">
                {{ session('status') }}
            </p>
        @endif

        {{ $slot }}

    </main>
</body>
</html>
