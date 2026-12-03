@include('errors.layout', [
    'code' => '429',
    'title' => __('Too many requests'),
    'heading' => __('Too many requests.'),
    'description' => __('Please wait a minute and try again.'),
])
