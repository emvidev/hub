@php
    $typeLabel = $feedbackType === \App\Models\Feedback::TYPE_BUG ? __('Bug report') : __('Feature request');
@endphp
{{ $typeLabel }} #{{ $feedbackId }}: {{ $feedbackTitle }}

{{ $feedbackDescription }}

{{ __('Workspace') }}: {{ $workspaceName }}
{{ __('Submitted by') }}: {{ $submitterEmail }}
@if ($pageUrl)
{{ __('Page') }}: {{ $pageUrl }}
@endif
@if ($attachmentCount > 0)
{{ __('Screenshots') }}: {{ $attachmentCount }}
@endif

{{ __('Open feedback inbox') }}: {{ route('admin.feedback') }}
