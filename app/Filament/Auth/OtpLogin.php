<?php

namespace App\Filament\Auth;

use App\Actions\OneTimePasswords\SendOneTimePassword;
use App\Actions\OneTimePasswords\VerifyOneTimePassword;
use App\Enums\FilamentPanel;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Passwordless sign-in, shared by every panel.
 *
 * Two steps inside one Livewire component: an address is entered and a
 * one-time code is emailed to it, then the same page asks for that code.
 * Nothing on the way is rate limited or made to wait — a new code can be
 * asked for at any moment, and each one retires the last. What keeps a
 * six-digit code out of reach of guessing is that each code burns after
 * `otp.max_attempts` wrong tries and expires after `otp.ttl` minutes.
 *
 * Each panel registers its own subclass so that its pages stay in its own
 * namespace and it can speak for itself on the way in.
 */
abstract class OtpLogin extends BaseLogin
{
    /**
     * Whether the page has moved on to asking for the code.
     */
    #[Locked]
    public bool $hasRequestedCode = false;

    /**
     * The address the outstanding code was sent to.
     *
     * Locked, and the only address step two signs in with, so the code can
     * never be put to use against an address it was not sent to.
     */
    #[Locked]
    public ?string $codeSentTo = null;

    /**
     * The panel this page signs people into.
     */
    abstract protected function panel(): FilamentPanel;

    /**
     * Step one: email a code to the address that was entered.
     */
    public function requestCode(): void
    {
        // Only the address is validated: on step two the code field is on the
        // form too, and is empty by design when a code is being asked for.
        $this->validateOnly('data.email', [
            'data.email' => ['required', 'string', 'email'],
        ], attributes: ['data.email' => 'email address']);

        $email = is_string($this->data['email'] ?? null) ? trim($this->data['email']) : '';

        $failure = $this->issueCode($email);

        if ($failure !== null) {
            throw ValidationException::withMessages(['data.email' => $failure]);
        }

        $this->hasRequestedCode = true;
        $this->codeSentTo = $email;
        $this->data['code'] = null;
    }

    /**
     * Step two: email a fresh code to the same address.
     */
    public function resendCode(): void
    {
        if (! $this->hasRequestedCode || $this->codeSentTo === null) {
            return;
        }

        $this->resetErrorBag();
        $this->data['code'] = null;

        $failure = $this->issueCode($this->codeSentTo);

        if ($failure !== null) {
            Notification::make()
                ->title('We could not send a new code')
                ->body($failure)
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('New code sent')
            ->body('Only the newest code will work.')
            ->success()
            ->send();
    }

    /**
     * Go back to step one so a different address can be entered.
     */
    public function startOver(): void
    {
        $email = $this->codeSentTo ?? ($this->data['email'] ?? null);

        $this->hasRequestedCode = false;
        $this->codeSentTo = null;

        $this->resetErrorBag();
        $this->form->fill(['email' => $email]);
    }

    /**
     * Check the submitted code and sign the user in.
     */
    public function authenticate(): ?LoginResponse
    {
        if (! $this->hasRequestedCode || $this->codeSentTo === null) {
            $this->requestCode();

            return null;
        }

        $data = $this->form->getState();

        $user = $this->findUser($this->codeSentTo);

        if (! $user instanceof User) {
            $this->throwFailureValidationException();
        }

        $result = app(VerifyOneTimePassword::class)($user, is_string($data['code'] ?? null) ? $data['code'] : '');

        if (! $result->isVerified()) {
            // Cleared so the boxes are ready for the next try, and so the
            // same digits can be submitted again once retyped.
            $this->data['code'] = null;

            throw ValidationException::withMessages([
                'data.code' => $result->message(),
            ]);
        }

        // Receiving the code proves the address belongs to them, which is the
        // same thing a verification email would have established.
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        Filament::auth()->login($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }

    /**
     * Email a fresh code to an address that may use this panel.
     *
     * @return string|null Why no code went out, or null once one has.
     */
    protected function issueCode(string $email): ?string
    {
        $user = User::query()->withEmail($email)->first();

        // The page says so rather than pretending a code is on its way. A
        // knowing trade for two small internal panels: see .ai/rules/otp.md.
        // An account that exists but may not use this page — another
        // tenant's, on this tenant's subdomain — reads the same as none.
        if (! $user instanceof User || ! $this->mayUseThisPanel($user)) {
            return 'There is no account for that email address.';
        }

        if (! $user->is_active) {
            return 'This account is blocked. Ask whoever runs it to unblock it.';
        }

        try {
            app(SendOneTimePassword::class)($user);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return 'Our email service did not accept the message. Please try again.';
        }

        return null;
    }

    /**
     * The account behind an address, if it may sign in to this panel.
     */
    /**
     * The account a code may go to, or sign in with: it exists, it is not
     * blocked, and it may use this panel.
     */
    protected function findUser(string $email): ?User
    {
        $user = User::query()->withEmail($email)->first();

        if (! ($user instanceof User) || ! $user->is_active || ! $this->mayUseThisPanel($user)) {
            return null;
        }

        return $user;
    }

    /**
     * Whether this account belongs on this panel's sign-in page, blocked or not.
     *
     * The panel's own access check, minus the block, so a blocked account is
     * told it is blocked rather than that it does not exist. A tenant's page
     * narrows this to that tenant's roster (Tenant\Auth\Login).
     */
    protected function mayUseThisPanel(User $user): bool
    {
        return match ($this->panel()) {
            FilamentPanel::Platform => $user->isAdmin(),
            FilamentPanel::Tenant => $user->isAdmin() || $user->tenants()->exists(),
        };
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getCodeFormComponent(),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.auth.sign-in-styles'),
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
                $this->getFormContentComponent(),
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            // A closure on purpose: the content schema is built once per
            // request, before the action that moves the page to step two has
            // run, so anything resolved eagerly describes the step just left.
            ->livewireSubmitHandler(fn (): string => $this->hasRequestedCode ? 'authenticate' : 'requestCode')
            ->footer([
                // Keyed per step so Livewire draws each step's button fresh
                // rather than patching one into the other.
                Actions::make($this->getPrimaryFormActions())
                    ->fullWidth()
                    ->key(fn (): string => 'form-actions-'.($this->hasRequestedCode ? 'code' : 'email')),
                $this->getFormNoteComponent(),
                Actions::make($this->getSecondaryFormActions())
                    ->alignment(Alignment::Center)
                    ->key('form-secondary-actions'),
            ]);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Medium;
    }

    public function getTitle(): string|Htmlable
    {
        return 'Sign in';
    }

    public function getHeading(): string|Htmlable|null
    {
        return $this->hasRequestedCode ? 'Check your email' : 'Welcome back';
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! $this->hasRequestedCode) {
            return $this->panel()->signInDescription();
        }

        return new HtmlString(sprintf(
            'Enter the %d-digit code we sent to<br><strong class="fi-otp-address">%s</strong>',
            $this->codeLength(),
            e((string) $this->codeSentTo),
        ));
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email address')
            ->email()
            ->required()
            ->placeholder('you@example.com')
            ->autocomplete('username')
            ->autofocus()
            ->visible(fn (): bool => ! $this->hasRequestedCode);
    }

    protected function getCodeFormComponent(): Component
    {
        return OneTimeCodeInput::make('code')
            ->label('Sign-in code')
            ->hiddenLabel()
            ->length($this->codeLength())
            ->required()
            // Typing or pasting the last digit signs in; no button press needed.
            ->submitOnCompletion()
            ->autofocus()
            ->extraAlpineAttributes([
                // A pasted code fills every box from the first, whichever box
                // has focus and whatever else came with it ("Code: 123 456").
                'x-on:paste.prevent' => 'distribute($event.clipboardData.getData(\'text\')); commit(); focusInput(getFirstEmptyInputIndex()); submitIfComplete()',
                // A rejected code is cleared on the server; once the empty
                // value lands, the cursor goes back to the first box.
                'x-init' => '$watch(\'state\', (value) => { if (! value) { $nextTick(() => focusInput(0)) } })',
            ])
            ->validationAttribute('code')
            ->visible(fn (): bool => $this->hasRequestedCode);
    }

    /**
     * One line of help under the button, worded for the step it sits on.
     */
    protected function getFormNoteComponent(): Component
    {
        return Html::make(fn (): HtmlString => new HtmlString(sprintf(
            '<p class="fi-otp-note">%s</p>',
            $this->hasRequestedCode
                ? sprintf('The code expires in %d minutes. Can\'t find it? Check your spam folder.', config()->integer('otp.ttl'))
                : 'We\'ll email you a one-time code. No password needed.',
        )));
    }

    /**
     * How many digits a code carries.
     */
    protected function codeLength(): int
    {
        return config()->integer('otp.length');
    }

    /**
     * Every action the form can show, in the order it shows them.
     *
     * The list is fixed and each action decides whether it belongs on the step
     * being rendered: this runs while the schema is built, which is before the
     * action that changed the step has run.
     *
     * @return array<Action|ActionGroup>
     */
    protected function getFormActions(): array
    {
        return [
            ...$this->getPrimaryFormActions(),
            ...$this->getSecondaryFormActions(),
        ];
    }

    /**
     * The one button that submits the form, whichever step it is on.
     *
     * @return array<Action|ActionGroup>
     */
    protected function getPrimaryFormActions(): array
    {
        return [
            $this->getRequestCodeFormAction(),
            $this->getAuthenticateFormAction(),
        ];
    }

    /**
     * The ways out of step two, shown beneath the button as links.
     *
     * @return array<Action|ActionGroup>
     */
    protected function getSecondaryFormActions(): array
    {
        return [
            $this->getResendCodeFormAction(),
            $this->getStartOverFormAction(),
        ];
    }

    protected function getRequestCodeFormAction(): Action
    {
        return Action::make('requestCode')
            ->label('Continue')
            ->icon(Heroicon::ArrowRight)
            ->iconPosition(IconPosition::After)
            ->submit('requestCode')
            ->visible(fn (): bool => ! $this->hasRequestedCode);
    }

    protected function getAuthenticateFormAction(): Action
    {
        return Action::make('authenticate')
            ->label('Sign in')
            ->submit('authenticate')
            ->visible(fn (): bool => $this->hasRequestedCode);
    }

    protected function getResendCodeFormAction(): Action
    {
        return Action::make('resendCode')
            ->label('Resend code')
            ->icon(Heroicon::OutlinedArrowPath)
            ->link()
            ->color('gray')
            ->action('resendCode')
            ->visible(fn (): bool => $this->hasRequestedCode);
    }

    protected function getStartOverFormAction(): Action
    {
        return Action::make('startOver')
            ->label('Use a different email')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->link()
            ->color('gray')
            ->action('startOver')
            ->visible(fn (): bool => $this->hasRequestedCode);
    }

    /**
     * The panel never distinguishes a wrong code from an unusable account.
     */
    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.code' => 'That code is not correct.',
        ]);
    }
}
