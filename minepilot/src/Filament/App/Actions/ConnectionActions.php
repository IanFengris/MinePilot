<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\App\Actions;

use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\Response;
use MinePilot\Ai\Dto\ModelInfo;
use MinePilot\Ai\ModelCatalog;
use MinePilot\Connections\ConnectionService;
use MinePilot\Connections\Contracts\OAuthConnector;
use MinePilot\Connections\OAuth\ChatGptEndpoints;
use MinePilot\Enums\ProviderType;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Exceptions\ProviderError;
use MinePilot\Filament\App\Pages\AiConnections;

/**
 * Builds the Filament actions (modals) of the AI Connections page. Calls only application services.
 * Never prefills a secret field and never puts a credential into a notification.
 */
final class ConnectionActions
{
    /** Argument name carrying the provider value from the card button. */
    public const ARG_PROVIDER = 'provider';

    public function __construct(
        private readonly ConnectionService $connections,
        private readonly OAuthConnector $oauth,
        private readonly ModelCatalog $models,
    ) {
    }

    /** @param Closure(): User $user */
    public function connect(Closure $user): Action
    {
        return Action::make('connect')
            ->modalHeading(fn (array $arguments): string => __('minepilot::connections.connect.heading', ['provider' => $this->provider($arguments)->label()]))
            ->modalSubmitActionLabel(__('minepilot::connections.buttons.connect'))
            ->schema(fn (array $arguments): array => $this->provider($arguments)->requiresBaseUrl()
                ? [
                    TextInput::make('base_url')->label(__('minepilot::connections.fields.base_url'))->helperText(__('minepilot::connections.fields.base_url_help'))->placeholder(__('minepilot::connections.fields.base_url_placeholder'))->url()->required(),
                    TextInput::make('api_key')->label(__('minepilot::connections.fields.api_key'))->helperText(__('minepilot::connections.fields.api_key_optional'))->password()->autocomplete('off'),
                ]
                : [TextInput::make('api_key')->label(__('minepilot::connections.fields.api_key'))->password()->autocomplete('off')->required()])
            ->action(fn (array $data, array $arguments, Action $action) => $this->run($action, fn () => $this->connections->connectWithApiKey(
                $user(),
                $this->provider($arguments),
                (string) ($data['api_key'] ?? ''),
                $data['base_url'] ?? null,
            ), 'connected'));
    }

    /** @param Closure(): User $user */
    public function test(Closure $user): Action
    {
        return Action::make('test')->action(function (array $arguments) use ($user): void {
            $this->run(null, function () use ($user, $arguments): void {
                $result = $this->connections->test($user(), $this->provider($arguments));
                $notification = Notification::make()->title($result->ok ? __('minepilot::connections.notifications.test_ok') : __('minepilot::connections.notifications.test_failed'));
                ($result->ok ? $notification->success() : $notification->danger()->body($result->message))->send();
            });
        });
    }

    /** @param Closure(): User $user */
    public function disconnect(Closure $user): Action
    {
        return Action::make('disconnect')->requiresConfirmation()
            ->modalHeading(__('minepilot::connections.disconnect.heading'))
            ->modalDescription(fn (array $arguments): string => $this->provider($arguments) === ProviderType::ChatGptPlan
                ? __('minepilot::connections.disconnect.description_chatgpt') : __('minepilot::connections.disconnect.description'))
            ->action(fn (array $arguments) => $this->run(null, fn () => $this->connections->disconnect($user(), $this->provider($arguments)), 'disconnected'));
    }

    /** @param Closure(): User $user */
    public function setDefault(Closure $user): Action
    {
        return Action::make('setDefault')
            ->modalHeading(__('minepilot::connections.default.heading'))
            ->schema(fn (array $arguments): array => [
                Select::make('model')->label(__('minepilot::connections.fields.default_model'))
                    ->options(fn (): array => $this->modelOptions($user(), $this->provider($arguments)))->searchable(),
            ])
            ->action(fn (array $data, array $arguments) => $this->run(null, fn () => $this->connections->setDefault(
                $user(),
                $this->provider($arguments),
                $data['model'] ?? null,
            ), 'default_set'));
    }

    /** @param Closure(): User $user */
    public function chatgptSignIn(Closure $user): Action
    {
        return Action::make('chatgptSignIn')
            ->modalHeading(__('minepilot::connections.chatgpt.heading'))
            ->mountUsing(function (Schema $schema, Action $action) use ($user): void {
                /** @var AiConnections $page */
                $page = $action->getLivewire();

                try {
                    $page->chatgptAuthUrl = $this->oauth->start($user());
                } catch (MinePilotException $e) { // e.g. the admin turned the login off while the page was open
                    Notification::make()->danger()->title($e->userMessage())->send();
                    $action->cancel();
                }
                $schema->fill();
            })
            ->schema(fn (AiConnections $livewire): array => [
                Html::make(fn (): HtmlString => $this->stepsHtml((string) $livewire->chatgptAuthUrl)),
                TextInput::make('pasted_url')->label(__('minepilot::connections.chatgpt.paste_label'))->required(),
            ])
            ->extraModalFooterActions([
                Action::make('chatgptImportInstead')->link()->label(__('minepilot::connections.chatgpt.import_instead'))
                    ->action(fn (AiConnections $livewire) => $livewire->replaceMountedAction('chatgptImport')),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action, fn () => $this->oauth->completeFromPastedUrl($user(), (string) $data['pasted_url']), 'connected'))
            ->after(fn (AiConnections $livewire) => $livewire->chatgptAuthUrl = null);
    }

    /** @param Closure(): User $user */
    public function chatgptImport(Closure $user): Action
    {
        return Action::make('chatgptImport')
            ->modalHeading(__('minepilot::connections.chatgpt.import_heading'))
            ->modalDescription(__('minepilot::connections.chatgpt.import_help'))
            ->schema([Textarea::make('credentials_json')->label(__('minepilot::connections.chatgpt.import_label'))->rows(6)->required()->autocomplete('off')])
            ->action(fn (array $data, Action $action) => $this->run($action, function () use ($data, $user): void {
                $decoded = json_decode((string) $data['credentials_json'], true);
                $this->oauth->importCredentials($user(), is_array($decoded) ? $decoded : []);
            }, 'connected'));
    }

    /** Runs a service call and turns domain errors into a notification; keeps the modal open on failure. */
    private function run(?Action $action, Closure $work, ?string $successKey = null): void
    {
        try {
            $work();
        } catch (MinePilotException $e) {
            Notification::make()->danger()->title($e->userMessage())->send();
            $action?->halt();

            return;
        }

        if ($successKey !== null) {
            Notification::make()->success()->title(__('minepilot::connections.notifications.'.$successKey))->send();
        }
    }

    /**
     * SECURITY: an unknown or tampered argument is a 404, never a silent fallback to another provider.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function provider(array $arguments): ProviderType
    {
        return ProviderType::tryFrom((string) ($arguments[self::ARG_PROVIDER] ?? '')) ?? abort(Response::HTTP_NOT_FOUND);
    }

    /** @return array<string, string> */
    private function modelOptions(User $user, ProviderType $provider): array
    {
        $connection = $this->connections->connectionFor($user, $provider);

        if ($connection === null) {
            return [];
        }

        try {
            $list = $this->models->forProvider($connection);
        } catch (ProviderError) {
            return [];
        }

        return collect($list)->mapWithKeys(fn (ModelInfo $model): array => [$model->id => $model->label])->all();
    }

    private function stepsHtml(string $url): HtmlString
    {
        // Only ever link to OpenAI's sign-in page, whatever the page state holds.
        $link = ! str_starts_with($url, ChatGptEndpoints::AUTHORIZE.'?') ? '' : '<p><a href="'.e($url).'" target="_blank" rel="noopener noreferrer" class="fi-link">'
            .e(__('minepilot::connections.chatgpt.open_link')).'</a></p>';

        return new HtmlString('<p>'.e(__('minepilot::connections.chatgpt.steps')).'</p>'.$link);
    }
}
