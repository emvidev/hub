@include('errors.layout', [
    'code' => '403',
    'title' => __('Access denied'),
    'heading' => __("You don't have access to this page."),
    'actions' => new \Illuminate\Support\HtmlString('<a href="'.e(url('/dashboard')).'" class="btn btn-primary">'.e(__('Go to dashboard')).'</a>'),
])
