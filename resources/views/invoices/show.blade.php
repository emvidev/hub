@extends('layouts.app')

@section('title', $invoice->prefix . '-' . $invoice->number)

@section('content')
    @include('partials.header')

    <!-- ========== MAIN CONTENT ========== -->
    <div class="-mt-px">
        @include('partials.sidebar')

        <!-- Content -->
        <div class="w-full lg:ps-64">
            <div class="p-4 sm:p-6 space-y-4 sm:space-y-6">
                <livewire:invoices.invoice-detail :invoice="$invoice" />
            </div>
        </div>
        <!-- End Content -->
    </div>
    <!-- ========== END MAIN CONTENT ========== -->
@endsection
