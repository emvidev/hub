<?php

use App\Mail\AdminNewFeedbackMail;
use App\Models\Feedback;
use App\Models\FeedbackAttachment;
use App\Models\User;
use App\Services\CurrentWorkspace;
use App\Support\ActionRateLimiter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public bool $open = false;

    public string $type = Feedback::TYPE_BUG;

    public string $title = '';

    public string $description = '';

    /** @var array<int, UploadedFile> */
    public array $attachments = [];

    public bool $featureConsent = false;

    public ?string $pageUrl = null;

    #[On('open-feedback-sheet')]
    public function openSheet(?string $type = null, ?string $pageUrl = null): void
    {
        $this->resetValidation();
        $this->type = in_array($type, [Feedback::TYPE_BUG, Feedback::TYPE_FEATURE], true)
            ? $type
            : Feedback::TYPE_BUG;
        $this->title = '';
        $this->description = '';
        $this->attachments = [];
        $this->featureConsent = false;
        $this->pageUrl = $pageUrl !== null && $pageUrl !== ''
            ? Str::limit($pageUrl, 500, '')
            : Str::limit((string) request()->header('Referer', request()->fullUrl()), 500, '');
        $this->open = true;
    }

    public function setType(string $type): void
    {
        if (! in_array($type, [Feedback::TYPE_BUG, Feedback::TYPE_FEATURE], true)) {
            return;
        }

        $this->type = $type;
        if ($type === Feedback::TYPE_BUG) {
            $this->featureConsent = false;
        }
        $this->resetValidation();
    }

    public function removeAttachment(int $index): void
    {
        if (array_key_exists($index, $this->attachments)) {
            unset($this->attachments[$index]);
            $this->attachments = array_values($this->attachments);
        }
    }

    public function submit(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $workspace = app(CurrentWorkspace::class)->get();

        if ($workspace === null) {
            return;
        }

        $retryAfter = ActionRateLimiter::hitOrFail('feedback-submit', $user->id, 10);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('title', trans_choice(
                'Too many feedback submissions. Try again in :count minute.|Too many feedback submissions. Try again in :count minutes.',
                $minutes,
                ['count' => $minutes],
            ));

            return;
        }

        $rules = [
            'type' => ['required', Rule::in([Feedback::TYPE_BUG, Feedback::TYPE_FEATURE])],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:5000'],
            'attachments' => ['array', 'max:3'],
            'attachments.*' => ['file', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
        ];

        if ($this->type === Feedback::TYPE_FEATURE) {
            $rules['featureConsent'] = ['accepted'];
        }

        $this->validate($rules, [
            'featureConsent.accepted' => __('Please confirm you understand how feature requests are reviewed.'),
        ]);

        $consentVersion = (string) config('hub.feedback.feature_consent.version', '2026-12-feature-v1');
        $appVersion = config('hub.app_version');
        $userAgent = request()->userAgent();

        $feedback = Feedback::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'type' => $this->type,
            'title' => trim($this->title),
            'description' => trim($this->description),
            'status' => Feedback::STATUS_NEW,
            'page_url' => $this->pageUrl !== null && $this->pageUrl !== '' ? Str::limit($this->pageUrl, 500, '') : null,
            'user_agent' => $userAgent !== null && $userAgent !== '' ? Str::limit($userAgent, 500, '') : null,
            'app_version' => is_string($appVersion) && $appVersion !== '' ? Str::limit($appVersion, 64, '') : null,
            'feature_consent_accepted_at' => $this->type === Feedback::TYPE_FEATURE ? now() : null,
            'feature_consent_version' => $this->type === Feedback::TYPE_FEATURE ? $consentVersion : null,
        ]);

        $disk = (string) config('hub.feedback_disk', 'local');
        $storedCount = 0;

        foreach ($this->attachments as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $storedPath = $file->store("feedback/{$workspace->id}/{$feedback->id}", $disk);
            if ($storedPath === false) {
                continue;
            }

            FeedbackAttachment::create([
                'feedback_id' => $feedback->id,
                'disk' => $disk,
                'path' => $storedPath,
                'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                'mime_type' => Str::limit((string) ($file->getMimeType() ?? 'application/octet-stream'), 100, ''),
                'size_bytes' => (int) ($file->getSize() ?? 0),
            ]);

            $storedCount++;
        }

        $adminEmail = config('hub.admin_email');
        if (is_string($adminEmail) && $adminEmail !== '') {
            Mail::to($adminEmail)->queue(
                AdminNewFeedbackMail::fromFeedback($feedback, $workspace->name, $user->email, $storedCount)
            );
        }

        $this->open = false;
        $this->reset(['title', 'description', 'attachments', 'featureConsent']);

        $this->dispatch('feedback-submitted');
        $this->dispatch('notify', message: $feedback->type === Feedback::TYPE_BUG
            ? __("Thanks, we've got your report.")
            : __("Thanks! We'll review your request."));
    }
};
?>

<x-ui.bottom-sheet
    wire:model="open"
    :flush="true"
    x-on:open-feedback-sheet.window="$wire.openSheet($event.detail?.type ?? null, window.location.pathname + window.location.search)"
>
    <form wire:submit="submit" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-border-subtle px-6 py-4">
            <x-ui.heading size="lg">{{ __('Send feedback') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ __('Report a bug or request a feature for Hub.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    wire:click="setType('bug')"
                    @class([
                        'flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition-colors',
                        'border-accent bg-accent text-accent-foreground shadow-xs' => $type === 'bug',
                        'border-border-subtle bg-surface text-ink-muted hover:bg-surface-subtle hover:text-ink' => $type !== 'bug',
                    ])
                >
                    <x-ui.icon name="bug" class="text-xs" />
                    <span>{{ __('Report a bug') }}</span>
                </button>
                <button
                    type="button"
                    wire:click="setType('feature')"
                    @class([
                        'flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition-colors',
                        'border-accent bg-accent text-accent-foreground shadow-xs' => $type === 'feature',
                        'border-border-subtle bg-surface text-ink-muted hover:bg-surface-subtle hover:text-ink' => $type !== 'feature',
                    ])
                >
                    <x-ui.icon name="lightbulb" class="text-xs" />
                    <span>{{ __('Request a feature') }}</span>
                </button>
            </div>

            <div>
                <x-ui.input
                    wire:model="title"
                    :label="__('Title')"
                    :placeholder="$type === 'bug' ? __('What went wrong?') : __('What would help your workflow?')"
                    maxlength="120"
                    required
                    :error="$errors->first('title')"
                />
            </div>

            <div>
                <x-ui.textarea
                    wire:model="description"
                    :label="__('Details')"
                    :placeholder="$type === 'bug' ? __('Steps to reproduce, what you expected, and what happened instead.') : __('Describe what you are trying to do and why it would help.')"
                    rows="4"
                    maxlength="5000"
                    required
                    :error="$errors->first('description')"
                />
            </div>

            <div class="space-y-2">
                <label class="block text-sm font-medium text-ink">
                    {{ __('Screenshots (optional, up to 3 PNG/JPG/WebP, max 3 MB each)') }}
                </label>
                <input
                    type="file"
                    wire:model="attachments"
                    multiple
                    accept="image/png,image/jpeg,image/webp"
                    class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border file:border-border-subtle file:bg-surface-subtle file:px-3 file:py-2 file:text-xs file:font-medium file:text-ink hover:file:bg-surface"
                />
                @error('attachments')
                    <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                @error('attachments.*')
                    <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                @if (count($attachments) > 0)
                    <ul class="space-y-1.5">
                        @foreach ($attachments as $index => $file)
                            <li class="flex items-center justify-between rounded-lg border border-border-subtle bg-surface-subtle px-3 py-1.5 text-xs text-ink">
                                <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                                <button type="button" wire:click="removeAttachment({{ $index }})" class="ml-2 text-ink-muted hover:text-ink">
                                    {{ __('Remove') }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($type === 'feature')
                <div class="rounded-xl border border-border-subtle bg-surface-subtle p-3.5">
                    <label class="flex cursor-pointer items-start gap-2.5 text-xs leading-relaxed text-ink">
                        <input
                            type="checkbox"
                            wire:model.live="featureConsent"
                            class="mt-0.5 size-4 rounded border-border-subtle text-accent focus:ring-accent"
                        />
                        <span>{{ config('hub.feedback.feature_consent.text') }}</span>
                    </label>
                    @error('featureConsent')
                        <p class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            <p class="text-xs text-ink-muted">
                {{ __("We'll include: page, browser") }}@if ($pageUrl) ({{ $pageUrl }})@endif.
            </p>
        </div>

        <div class="flex shrink-0 items-center justify-end gap-3 border-t border-border-subtle bg-surface-subtle/70 px-6 py-4">
            <x-ui.button type="button" variant="ghost" x-on:click="$wire.set('open', false)">
                {{ __('Cancel') }}
            </x-ui.button>
            <x-ui.button
                type="submit"
                :disabled="$type === 'feature' && ! $featureConsent"
                wire:loading.attr="disabled"
            >
                {{ $type === 'bug' ? __('Submit bug report') : __('Submit feature request') }}
            </x-ui.button>
        </div>
    </form>
</x-ui.bottom-sheet>
