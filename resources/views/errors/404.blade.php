@php
    $isLoggedIn = false;
    try {
        $isLoggedIn = request()->user() !== null;
    } catch (\Throwable) {
        $isLoggedIn = false;
    }
    $targetUrl = $isLoggedIn ? url('/dashboard') : url('/login');
    $targetLabel = $isLoggedIn ? __('Go to dashboard') : __('Log in');
@endphp
@include('errors.layout', [
    'code' => '404',
    'title' => __('Page not found'),
    'heading' => __("We couldn't find that page."),
    'description' => __('It may have been moved or deleted.'),
    'actions' => new \Illuminate\Support\HtmlString('<a href="'.e($targetUrl).'" class="btn btn-primary">'.e($targetLabel).'</a>'),
])
