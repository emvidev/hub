{{ __('Upgrade to Pro request') }}

{{ __('Workspace') }}: {{ $workspace->name }} ({{ $workspace->id }})
{{ __('Requester') }}: {{ $requester->name }} <{{ $requester->email }}>
{{ __('Date') }}: {{ $requestedAtDate }}

{{ __('Current usage') }}:
- {{ __('Clients') }}: {{ $usage['clients'] }}
- {{ __('Catalog items') }}: {{ $usage['catalog_items'] }}
- {{ __('Active purchases') }}: {{ $usage['active_purchases'] }}
- {{ __('Hub invoices this month') }}: {{ $usage['hub_invoices_this_month'] }}
