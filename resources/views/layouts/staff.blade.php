<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@hasSection('title')@yield('title') | {{ config('app.name') }}@else{{ config('app.name') }}@endif</title>
        <meta name="description" content="Web-Based Student Individual Inventory Management System for the Guidance and Counseling Services of City College of Tagaytay.">
        <meta property="og:title" content="@hasSection('title')@yield('title') | {{ config('app.name') }}@else{{ config('app.name') }}@endif">
        <meta property="og:description" content="Web-Based Student Individual Inventory Management System for the Guidance and Counseling Services of City College of Tagaytay.">
        <meta property="og:type" content="website">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('styles')
    </head>
    <body class="font-sans text-foreground bg-background antialiased selection:bg-primary/20">
        @php
            $user = Auth::user();
            $isCounselor = $user->isCounselor();
            $staffRoleLabel = ($user->role === 'system_admin' ? 'Guidance Director' : str_replace('_', ' ', $user->role)) . ($isCounselor ? ' • ' . ($user->assignedDepartment?->name ?? 'Unassigned') : '');

            $isQbRoute = request()->routeIs('question-bank.*');
            $isSchedulesRoute = request()->routeIs('schedules.*');
            $isFlagSettingsRoute = request()->routeIs('flag-settings.*');
            $isQbGroupActive = $isQbRoute || $isSchedulesRoute || $isFlagSettingsRoute;

            $qbSubItems = [
                ['route' => 'question-bank.index', 'label' => 'Question Bank', 'isActive' => $isQbRoute],
                ['route' => 'schedules.index', 'label' => 'Schedules', 'isActive' => $isSchedulesRoute],
            ];

            if ($user->isAdmin()) {
                $qbSubItems[] = ['route' => 'flag-settings.index', 'label' => 'Flag Settings', 'isActive' => $isFlagSettingsRoute];
            }

            // Navigation icons
            $icons = [
                'dashboard' => 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
                'students' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
                'submissions' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
                'flags' => 'M3 3v1.5M3 21v-6m0 0 2.77-.693a9 9 0 0 1 6.208.682l.108.054a9 9 0 0 0 6.086.71l3.114-.732a48.524 48.524 0 0 1-.005-10.499l-3.11.73a9 9 0 0 1-6.085-.711l-.108-.054a9 9 0 0 0-6.208-.682L3 4.5M3 15V4.5',
                'analytics' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
                'announcements' => 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 1 1 0-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 0 1-1.44-4.282m3.102.069a18.03 18.03 0 0 1-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 0 1 8.835 2.535M10.34 6.66a23.847 23.847 0 0 0 8.835-2.535m0 0A23.74 23.74 0 0 0 18.795 3m.38 1.125a23.91 23.91 0 0 1 1.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 0 0 1.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 0 1 0 3.46',
                'institution' => 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z',
                'accounts' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
                'activity-logs' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z',
            ];

            if ($isCounselor) {
                $navItems = [
                    ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => $icons['dashboard']],
                    ['route' => 'staff.students.index', 'label' => 'Student Profiles', 'icon' => $icons['students']],
                    ['route' => 'staff.inventory.index', 'label' => 'Submissions', 'icon' => $icons['submissions']],
                    ['route' => 'staff.flags.index', 'label' => 'Flagged Responses', 'icon' => $icons['flags']],
                    ['route' => 'analytics.index', 'label' => 'Analytics', 'icon' => $icons['analytics']],
                    ['route' => 'announcements.index', 'label' => 'Announcements', 'icon' => $icons['announcements']],
                    ['route' => 'my-activity.index', 'label' => 'My Activity', 'icon' => $icons['activity-logs']],
                ];
            } else {
                $adminTopItems = [
                    ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => $icons['dashboard']],
                    ['route' => 'announcements.index', 'label' => 'Announcements', 'icon' => $icons['announcements']],
                ];

                $adminBottomItems = [
                    ['route' => 'institution.index', 'label' => 'Institution Data', 'icon' => $icons['institution']],
                    ['route' => 'manage.accounts.index', 'label' => 'Account Management', 'icon' => $icons['accounts']],
                    ['route' => 'staff.students.index', 'label' => 'Student Profiles', 'icon' => $icons['students']],
                    ['route' => 'staff.inventory.index', 'label' => 'Submissions', 'icon' => $icons['submissions']],
                    ['route' => 'staff.flags.index', 'label' => 'Flagged Responses', 'icon' => $icons['flags']],
                    ['route' => 'analytics.index', 'label' => 'Analytics', 'icon' => $icons['analytics']],
                ];
            }
        @endphp

        <x-portal-shell
            :portal-label="$isCounselor ? 'Staff Portal' : 'Guidance Director Portal'"
            :mobile-title="$isCounselor ? 'CCT Staff Portal' : 'CCT Guidance Director Portal'"
            :role-label="$staffRoleLabel"
            :full-width="$fullWidth ?? false"
            :compact-chrome="$compactChrome ?? false"
        >
            <x-slot name="navigation">
                @if($isCounselor)
                    @foreach($navItems as $item)
                        @php
                            $routePrefix = str_ends_with($item['route'], '.index')
                                ? substr($item['route'], 0, -6)
                                : $item['route'];
                            
                            $isActive = request()->routeIs($routePrefix . '.*') || request()->routeIs($item['route']);
                        @endphp
                        <a href="{{ route($item['route']) }}" 
                           @if($isActive) aria-current="page" @endif
                           class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-token-md transition-colors duration-150 cursor-pointer {{ $isActive ? 'bg-primary/10 text-primary border border-primary/20 shadow-2xs font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium border border-transparent' }}">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 {{ $isActive ? 'text-primary' : 'text-muted-foreground' }}">
                              <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                @else
                    {{-- System Admin Navigation --}}
                    @foreach($adminTopItems as $item)
                        @php
                            $routePrefix = str_ends_with($item['route'], '.index')
                                ? substr($item['route'], 0, -6)
                                : $item['route'];
                            
                            $isActive = request()->routeIs($routePrefix . '.*') || request()->routeIs($item['route']);
                        @endphp
                        <a href="{{ route($item['route']) }}" 
                           @if($isActive) aria-current="page" @endif
                           class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-token-md transition-colors duration-150 cursor-pointer {{ $isActive ? 'bg-primary/10 text-primary border border-primary/20 shadow-2xs font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium border border-transparent' }}">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 {{ $isActive ? 'text-primary' : 'text-muted-foreground' }}">
                              <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            {{ $item['label'] }}
                        </a>
                    @endforeach

                    <!-- Question Bank Expandable Dropdown (Admin Only) -->
                    <div x-data="{ open: @js($isQbGroupActive) }" class="space-y-1">
                        <button type="button" 
                                @click="open = !open" 
                                :aria-expanded="open.toString()"
                                class="w-full min-h-[44px] flex items-center justify-between gap-3 px-3 py-2.5 rounded-token-md transition-colors duration-150 cursor-pointer {{ $isQbGroupActive ? 'bg-primary/10 text-primary font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium' }} border border-transparent">
                            <div class="flex items-center gap-3">
                                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 {{ $isQbGroupActive ? 'text-primary' : 'text-muted-foreground' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <span>Question Bank</span>
                            </div>
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" 
                                 class="w-4 h-4 transition-transform duration-150 {{ $isQbGroupActive ? 'text-primary' : 'text-muted-foreground' }}"
                                 :class="open ? 'rotate-180' : ''">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>

                        <div x-show="open" 
                             x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100 translate-y-0"
                             x-transition:leave-end="opacity-0 -translate-y-1"
                             class="ml-5 pl-3 border-l-2 border-border space-y-1 pt-1 pb-1">
                            @foreach($qbSubItems as $subItem)
                                <a href="{{ route($subItem['route']) }}" 
                                   @if($subItem['isActive']) aria-current="page" @endif
                                   class="min-h-[44px] flex items-center gap-2.5 px-3 py-2 rounded-token-sm text-sm transition-colors duration-150 cursor-pointer {{ $subItem['isActive'] ? 'bg-primary/10 text-primary font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $subItem['isActive'] ? 'bg-primary' : 'bg-border-strong' }}"></span>
                                    {{ $subItem['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    @foreach($adminBottomItems as $item)
                        @php
                            $routePrefix = str_ends_with($item['route'], '.index')
                                ? substr($item['route'], 0, -6)
                                : $item['route'];
                            
                            $isActive = request()->routeIs($routePrefix . '.*') || request()->routeIs($item['route']);
                        @endphp
                        <a href="{{ route($item['route']) }}" 
                           @if($isActive) aria-current="page" @endif
                           class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-token-md transition-colors duration-150 cursor-pointer {{ $isActive ? 'bg-primary/10 text-primary border border-primary/20 shadow-2xs font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium border border-transparent' }}">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 {{ $isActive ? 'text-primary' : 'text-muted-foreground' }}">
                              <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            {{ $item['label'] }}
                        </a>
                    @endforeach

                    <!-- System Monitoring (System Admin Only) -->
                    <div class="pt-3 mt-3 border-t border-border">
                        <p class="px-3 mb-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">System Monitoring</p>
                        @php $isActivityLogsActive = request()->routeIs('activity-logs.*'); @endphp
                        <a href="{{ route('activity-logs.index') }}" 
                           @if($isActivityLogsActive) aria-current="page" @endif
                           class="min-h-[44px] flex items-center gap-3 px-3 py-2.5 rounded-token-md transition-colors duration-150 cursor-pointer {{ $isActivityLogsActive ? 'bg-primary/10 text-primary border border-primary/20 shadow-2xs font-semibold' : 'text-muted-foreground hover:bg-muted hover:text-foreground font-medium border border-transparent' }}">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 shrink-0 {{ $isActivityLogsActive ? 'text-primary' : 'text-muted-foreground' }}">
                              <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['activity-logs'] }}" />
                            </svg>
                            Activity Logs
                        </a>
                    </div>
                @endif
            </x-slot>

            @isset($header)
                <x-slot name="header">
                    {{ $header }}
                </x-slot>
            @endisset

            {{ $slot }}
        </x-portal-shell>

        <!-- UI Enhancements -->
        <x-toast />
        <x-command-palette />
        <x-scroll-to-top />
        <x-logout-popup />
        <x-confirm-action-modal />
        <x-password-confirm-modal />
        
        @stack('scripts')
    </body>
</html>
