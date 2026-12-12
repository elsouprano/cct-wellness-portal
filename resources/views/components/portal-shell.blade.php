@props([
    'portalLabel' => 'Staff Portal',
    'mobileTitle' => 'CCT Staff Portal',
    'roleLabel' => '',
    'profileHref' => null,
    'fitViewport' => false,
    'fullWidth' => false,
    'compactChrome' => false,
])

@php
    $containerWidthClass = $fullWidth ? 'max-w-[1440px]' : 'max-w-7xl';
    $headerContainerClasses = $fitViewport
        ? "px-5 py-2.5 {$containerWidthClass} mx-auto"
        : ($compactChrome
            ? "px-4 sm:px-6 lg:px-6 py-2.5 lg:py-3 {$containerWidthClass} mx-auto"
            : "px-4 sm:px-6 py-4 lg:py-5 lg:px-8 {$containerWidthClass} mx-auto");
    $mainPaddingClasses = $fitViewport
        ? 'overflow-hidden flex flex-col p-2 sm:p-3 lg:p-3.5'
        : ($compactChrome
            ? 'overflow-y-auto p-4 sm:p-5 lg:px-6 lg:py-5'
            : 'overflow-y-auto p-4 sm:p-6 lg:p-8');
@endphp

<a href="#main-content" class="skip-link">Skip to main content</a>

<div x-data="{ sidebarOpen: false, logoutModalOpen: false }" @open-logout-modal.window="logoutModalOpen = true" class="flex h-screen h-[100dvh] overflow-hidden">
    
    <!-- Mobile sidebar backdrop -->
    <div x-show="sidebarOpen" style="display: none;" class="fixed inset-0 z-40 bg-foreground/50 lg:hidden" @click="sidebarOpen = false"
         x-transition:enter="transition-opacity ease-linear duration-200"
         x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-200"
         x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

    <!-- Sidebar -->
    <div :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" 
         class="fixed inset-y-0 left-0 z-50 lg:z-30 w-72 bg-surface border-r border-border flex flex-col transition-transform duration-200 ease-in-out -translate-x-full lg:translate-x-0 lg:static lg:flex-shrink-0">
        
        <!-- Logo -->
        <div class="min-h-[4.75rem] flex items-center px-6 py-3 border-b border-border shrink-0 bg-surface">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                <div class="w-10 h-10 bg-seal rounded-token-md flex items-center justify-center border border-border">
                    <img src="{{ asset('images/guidance-logo.png') }}" alt="CCT Logo" width="24" height="24" loading="eager" decoding="async" class="h-6 w-auto mix-blend-multiply" />
                </div>
                <span class="font-heading font-bold text-sm text-primary leading-tight">Student Individual Inventory<br><span class="text-xs text-muted-foreground font-sans tracking-wide uppercase">{{ $portalLabel }}</span></span>
            </a>
        </div>

        <!-- Nav Links -->
        <nav aria-label="Portal navigation" class="flex-1 overflow-y-auto px-4 py-6 space-y-1.5">
            <div class="px-3 pb-2 text-xs font-semibold text-muted-foreground uppercase tracking-wider">Main Navigation</div>
            {{ $navigation }}
        </nav>

        <!-- User Info & Logout -->
        <div class="border-t border-border/50 p-4 shrink-0 bg-muted/10">
            @if($profileHref)
                <a href="{{ $profileHref }}" class="flex items-center gap-3 rounded-xl p-1.5 -m-1.5 transition-colors {{ request()->routeIs('profile.*') ? 'bg-primary/10 text-primary' : 'hover:bg-muted/60' }}">
                    <div class="w-10 h-10 rounded-full overflow-hidden shrink-0 shadow-sm border {{ request()->routeIs('profile.*') ? 'border-primary/30' : 'border-border' }} bg-white">
                        <img src="{{ Auth::user()->avatar_url }}" alt="Avatar" width="40" height="40" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-foreground truncate leading-tight">{{ Auth::user()->first_name }} {{ Auth::user()->last_name }}</p>
                        <p class="text-[0.7rem] text-foreground/60 truncate uppercase tracking-wider font-bold mt-0.5">
                            {{ $roleLabel }}
                        </p>
                    </div>
                </a>
            @else
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full overflow-hidden shrink-0 shadow-sm border border-border bg-white">
                        <img src="{{ Auth::user()->avatar_url }}" alt="Avatar" width="40" height="40" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-foreground truncate leading-tight">{{ Auth::user()->first_name }} {{ Auth::user()->last_name }}</p>
                        <p class="text-[0.7rem] text-foreground/60 truncate uppercase tracking-wider font-bold mt-0.5">
                            {{ $roleLabel }}
                        </p>
                    </div>
                </div>
            @endif
            <!-- Logout Trigger -->
            <div class="w-full m-0">
                <button type="button" x-on:click.prevent="logoutModalOpen = true" title="Log Out"
                        class="mt-4 w-full min-h-[44px] flex items-center justify-center gap-2 text-sm font-semibold text-destructive-foreground hover:bg-destructive/15 bg-destructive-subtle py-2 px-3 rounded-token-md transition-colors duration-150 border border-destructive-border cursor-pointer">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 shrink-0">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75" />
                    </svg>
                    Log Out
                </button>
            </div>
        </div>
    </div>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden relative">
        <!-- Mobile Top Bar -->
        <header class="lg:hidden {{ $fitViewport ? 'min-h-[3rem] px-3 py-1' : 'min-h-[4rem] px-4 py-2' }} bg-surface border-b border-border shadow-2xs flex items-center justify-between shrink-0 relative z-30">
            <div class="flex items-center gap-2.5 min-w-0">
                <button type="button" @click="sidebarOpen = true" aria-label="Open navigation menu" class="min-w-[44px] min-h-[44px] inline-flex items-center justify-center -ml-1.5 rounded-token-md text-muted-foreground hover:text-foreground hover:bg-muted transition-colors cursor-pointer shrink-0">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6 shrink-0">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </button>
                <span class="font-heading font-bold text-sm sm:text-base text-primary truncate">{{ $mobileTitle }}</span>
            </div>
        </header>

        <!-- Page Header -->
        @isset($header)
            <header class="{{ $fitViewport ? 'hidden lg:block' : '' }} bg-surface border-b border-border shrink-0 shadow-2xs relative z-20">
                <div class="{{ $headerContainerClasses }}">
                    {{ $header }}
                </div>
            </header>
        @endisset

        <!-- Main scrollable area -->
        <main id="main-content" tabindex="-1" class="flex-1 min-h-0 {{ $mainPaddingClasses }} focus:outline-none">
            <div class="{{ $containerWidthClass }} w-full mx-auto {{ $fitViewport ? 'flex-1 min-h-0 flex flex-col' : '' }}">
                {{ $slot }}
            </div>
        </main>
        <!-- Logout Modal Built-in -->
        <div x-show="logoutModalOpen" x-cloak role="alertdialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center px-4 py-6 sm:px-0">
            <div x-show="logoutModalOpen" 
                 x-transition:enter="ease-out duration-200" 
                 x-transition:enter-start="opacity-0" 
                 x-transition:enter-end="opacity-100" 
                 x-transition:leave="ease-in duration-150" 
                 x-transition:leave-start="opacity-100" 
                 x-transition:leave-end="opacity-0" 
                 class="fixed inset-0 transform transition-opacity" 
                 @click="logoutModalOpen = false">
                <div class="absolute inset-0 bg-foreground/50"></div>
            </div>

            <div x-show="logoutModalOpen" 
                 x-transition:enter="ease-out duration-200" 
                 x-transition:enter-start="opacity-0 translate-y-2 sm:scale-95" 
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" 
                 x-transition:leave="ease-in duration-150" 
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" 
                 x-transition:leave-end="opacity-0 translate-y-2 sm:scale-95" 
                 class="bg-surface border border-border rounded-token-lg overflow-hidden shadow-xl transform transition-all sm:w-full sm:max-w-sm mx-auto relative z-50">
                <form method="POST" action="{{ route('logout') }}" class="p-6" x-on:submit="logoutModalOpen = false">
                    @csrf
                    <h2 class="font-heading text-lg font-bold text-foreground">
                        {{ __('Confirm Logout') }}
                    </h2>
                    <p class="mt-1.5 text-sm text-muted-foreground">
                        {{ __('Are you sure you want to log out of your account?') }}
                    </p>
                    <div class="mt-6 flex justify-end gap-3">
                        <x-secondary-button @click="logoutModalOpen = false" type="button">
                            {{ __('Cancel') }}
                        </x-secondary-button>
                        <x-danger-button type="submit">
                            {{ __('Log Out') }}
                        </x-danger-button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <x-inactivity-warning-modal />
</div>

