@include('errors.layout', [
    'code' => '500',
    'title' => __('Something went wrong'),
    'heading' => __('Something went wrong on our side.'),
    'description' => __("We've been notified. Please try again in a moment."),
])
