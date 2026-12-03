@include('errors.layout', [
    'code' => '503',
    'title' => __('Maintenance'),
    'heading' => __('Hub is being updated.'),
    'description' => __("We'll be back in a few minutes."),
])
