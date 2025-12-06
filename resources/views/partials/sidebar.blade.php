<!-- Sidebar Toggle -->
<div
    class="sticky top-0 inset-x-0 z-20 bg-white border-y px-4 sm:px-6 lg:px-8 lg:hidden dark:bg-zinc-800 dark:border-zinc-700">
    <div class="flex items-center py-2">
        <!-- Navigation Toggle -->
        <button type="button"
            class="size-8 flex justify-center items-center gap-x-2 border border-zinc-300 dark:border-zinc-600 text-zinc-800 hover:text-zinc-500 rounded-lg focus:outline-none focus:text-zinc-500 disabled:opacity-50 disabled:pointer-events-none dark:text-zinc-200 dark:hover:text-zinc-500 dark:focus:text-zinc-500"
            aria-haspopup="dialog" aria-expanded="false" aria-controls="hs-application-sidebar"
            aria-label="Toggle navigation" data-hs-overlay="#hs-application-sidebar">
            <span class="sr-only">Toggle Navigation</span>
            <i class="fa-thin fa-bars text-base"></i>
        </button>
        <!-- End Navigation Toggle -->

        <!-- Breadcrumb -->
        <ol class="ms-3 flex items-center whitespace-nowrap">
            <li class="flex items-center text-sm text-zinc-800 dark:text-zinc-400">
                {{ $breadcrumb ?? 'Dashboard' }}
            </li>
        </ol>
        <!-- End Breadcrumb -->
    </div>
</div>
<!-- End Sidebar Toggle -->

<!-- Sidebar -->
<div id="hs-application-sidebar"
    class="hs-overlay [--auto-close:lg] hs-overlay-open:translate-x-0 -translate-x-full transition-all duration-300 transform w-[260px] h-full hidden fixed inset-y-0 start-0 z-[60] bg-white border-e border-zinc-200 lg:block lg:translate-x-0 lg:end-auto lg:bottom-0 dark:bg-zinc-800 dark:border-zinc-700"
    role="dialog" tabindex="-1" aria-label="Sidebar">
    <div class="relative flex flex-col h-full max-h-full">
        <div class="px-6 pt-4">
            <!-- Logo -->
            <a class="flex-none rounded-xl text-xl inline-block font-semibold focus:outline-none focus:opacity-80"
                href="{{ route('dashboard') }}">
                <i class="fa-thin fa-hexagon-vertical-nft text-3xl text-primary-500"></i>
            </a>
        </div>

        <!-- Content -->
        <div
            class="h-full overflow-y-auto [&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-track]:bg-zinc-100 [&::-webkit-scrollbar-thumb]:bg-zinc-300 dark:[&::-webkit-scrollbar-track]:bg-zinc-700 dark:[&::-webkit-scrollbar-thumb]:bg-zinc-500">
            <nav class="hs-accordion-group p-3 w-full flex flex-col flex-wrap" data-hs-accordion-always-open>
                <ul class="flex flex-col space-y-1">
                    <li>
                        <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('dashboard') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:text-white dark:hover:bg-zinc-700"
                            href="{{ route('dashboard') }}">
                            <i class="fa-thin fa-house shrink-0 text-base"></i>
                            Dashboard
                        </a>
                    </li>

                    <li class="hs-accordion {{ request()->routeIs('clients.*') ? 'active' : '' }}"
                        id="clients-accordion">
                        <button type="button"
                            class="hs-accordion-toggle w-full text-start flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('clients.*') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                            aria-expanded="{{ request()->routeIs('clients.*') ? 'true' : 'false' }}"
                            aria-controls="clients-accordion-child">
                            <i class="fa-thin fa-users shrink-0 text-base"></i>
                            Clients
                            <i
                                class="fa-thin fa-chevron-down ms-auto shrink-0 text-sm transition-transform hs-accordion-active:rotate-180"></i>
                        </button>

                        <div id="clients-accordion-child"
                            class="hs-accordion-content w-full overflow-hidden transition-[height] duration-300 {{ request()->routeIs('clients.*') ? '' : 'hidden' }}"
                            role="region" aria-labelledby="clients-accordion">
                            <ul class="pt-1 ps-7">
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('clients.index') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('clients.index') }}">
                                        All Clients
                                    </a>
                                </li>
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('clients.create') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('clients.create') }}">
                                        Add New
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <li class="hs-accordion {{ request()->routeIs('websites.*') ? 'active' : '' }}"
                        id="websites-accordion">
                        <button type="button"
                            class="hs-accordion-toggle w-full text-start flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('websites.*') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                            aria-expanded="{{ request()->routeIs('websites.*') ? 'true' : 'false' }}"
                            aria-controls="websites-accordion-child">
                            <i class="fa-thin fa-globe shrink-0 text-base"></i>
                            Websites
                            <i
                                class="fa-thin fa-chevron-down ms-auto shrink-0 text-sm transition-transform hs-accordion-active:rotate-180"></i>
                        </button>

                        <div id="websites-accordion-child"
                            class="hs-accordion-content w-full overflow-hidden transition-[height] duration-300 {{ request()->routeIs('websites.*') ? '' : 'hidden' }}"
                            role="region" aria-labelledby="websites-accordion">
                            <ul class="pt-1 ps-7">
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('websites.index') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('websites.index') }}">
                                        All Websites
                                    </a>
                                </li>
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('websites.create') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('websites.create') }}">
                                        Add New
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <!-- Separator -->
                    <li class="pt-3 pb-2">
                        <div class="border-t border-zinc-200 dark:border-zinc-700"></div>
                    </li>

                    <li class="hs-accordion {{ request()->routeIs('services.*') ? 'active' : '' }}"
                        id="services-accordion">
                        <button type="button"
                            class="hs-accordion-toggle w-full text-start flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('services.*') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                            aria-expanded="{{ request()->routeIs('services.*') ? 'true' : 'false' }}"
                            aria-controls="services-accordion-child">
                            <i class="fa-thin fa-server shrink-0 text-base"></i>
                            Services
                            <i
                                class="fa-thin fa-chevron-down ms-auto shrink-0 text-sm transition-transform hs-accordion-active:rotate-180"></i>
                        </button>

                        <div id="services-accordion-child"
                            class="hs-accordion-content w-full overflow-hidden transition-[height] duration-300 {{ request()->routeIs('services.*') ? '' : 'hidden' }}"
                            role="region" aria-labelledby="services-accordion">
                            <ul class="pt-1 ps-7">
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('services.index') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('services.index') }}">
                                        All Services
                                    </a>
                                </li>
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('services.create') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('services.create') }}">
                                        Add New
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <li class="hs-accordion {{ request()->routeIs('plans.*') ? 'active' : '' }}" id="plans-accordion">
                        <button type="button"
                            class="hs-accordion-toggle w-full text-start flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('plans.*') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                            aria-expanded="{{ request()->routeIs('plans.*') ? 'true' : 'false' }}"
                            aria-controls="plans-accordion-child">
                            <i class="fa-thin fa-layer-group shrink-0 text-base"></i>
                            Plans
                            <i
                                class="fa-thin fa-chevron-down ms-auto shrink-0 text-sm transition-transform hs-accordion-active:rotate-180"></i>
                        </button>

                        <div id="plans-accordion-child"
                            class="hs-accordion-content w-full overflow-hidden transition-[height] duration-300 {{ request()->routeIs('plans.*') ? '' : 'hidden' }}"
                            role="region" aria-labelledby="plans-accordion">
                            <ul class="pt-1 ps-7">
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('plans.index') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('plans.index') }}">
                                        All Plans
                                    </a>
                                </li>
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('plans.create') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('plans.create') }}">
                                        Add New
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <li class="hs-accordion {{ request()->routeIs('invoices.*') ? 'active' : '' }}"
                        id="invoices-accordion">
                        <button type="button"
                            class="hs-accordion-toggle w-full text-start flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('invoices.*') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                            aria-expanded="{{ request()->routeIs('invoices.*') ? 'true' : 'false' }}"
                            aria-controls="invoices-accordion-child">
                            <i class="fa-thin fa-file-invoice shrink-0 text-base"></i>
                            Invoices
                            <i
                                class="fa-thin fa-chevron-down ms-auto shrink-0 text-sm transition-transform hs-accordion-active:rotate-180"></i>
                        </button>

                        <div id="invoices-accordion-child"
                            class="hs-accordion-content w-full overflow-hidden transition-[height] duration-300 {{ request()->routeIs('invoices.*') ? '' : 'hidden' }}"
                            role="region" aria-labelledby="invoices-accordion">
                            <ul class="pt-1 ps-7">
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('invoices.index') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('invoices.index') }}">
                                        All Invoices
                                    </a>
                                </li>
                                <li>
                                    <a class="flex items-center gap-x-3.5 py-2 px-2.5 {{ request()->routeIs('invoices.create') ? 'bg-zinc-100 dark:bg-zinc-700' : '' }} text-sm text-zinc-800 rounded-lg hover:bg-zinc-100 dark:hover:bg-zinc-700 dark:text-zinc-200"
                                        href="{{ route('invoices.create') }}">
                                        Create Invoice
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>
<!-- End Sidebar -->
