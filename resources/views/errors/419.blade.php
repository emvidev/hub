@include('errors.layout', [
    'code' => '419',
    'title' => __('Page expired'),
    'heading' => __('This page expired.'),
    'description' => __('For your security, pages expire after a while. Reload and try again.'),
    'actions' => new \Illuminate\Support\HtmlString(
        '<button type="button" onclick="location.reload()" class="btn btn-primary">'.e(__('Reload')).'</button>'
        .'<a href="'.e(url('/dashboard')).'" class="btn btn-outline">'.e(__('Go to dashboard')).'</a>'
    ),
])
