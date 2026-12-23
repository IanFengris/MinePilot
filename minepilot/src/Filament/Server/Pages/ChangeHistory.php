<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Filament\Server\Pages;

use App\Models\Server;
use App\Models\User;
use App\Traits\Filament\BlockAccessInConflict;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use MinePilot\Access\AccessGuard;
use MinePilot\Backups\ChangeDiff;
use MinePilot\Backups\RollbackService;
use MinePilot\Enums\AiPermission;
use MinePilot\Enums\ChangeStatus;
use MinePilot\Exceptions\MinePilotException;
use MinePilot\Models\ChangeRecord;

/**
 * "AI change history" page of the server panel: every change MinePilot made, with View diff and Roll back.
 * Holds view state only; rollbacks go through RollbackService. Full-backup restores are done on Pelican's backup page.
 */
final class ChangeHistory extends Page implements HasActions, HasTable
{
    use BlockAccessInConflict {
        canAccess as private canAccessOutsideConflict;
    }
    use InteractsWithActions;
    use InteractsWithTable;

    /** Pelican's own backup list page (UNVERIFIED class name; the link is hidden when it does not exist). */
    private const BACKUP_RESOURCE = 'App\\Filament\\Server\\Resources\\Backups\\BackupResource';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-history';

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'ai-change-history';

    protected string $view = 'minepilot::filament.change-history';

    private AccessGuard $access;

    private RollbackService $rollbacks;

    private ChangeDiff $diffs;

    /** Livewire method injection (plan 2.2 allows resolving in boot()). */
    public function boot(AccessGuard $access, RollbackService $rollbacks, ChangeDiff $diffs): void
    {
        $this->access = $access;
        $this->rollbacks = $rollbacks;
        $this->diffs = $diffs;
    }

    public static function canAccess(): bool
    {
        if (! self::canAccessOutsideConflict()) {
            return false;
        }

        $user = auth()->user();
        // SECURITY: the server is always the Filament tenant, never request input.
        $server = Filament::getTenant();

        // Static Filament hook: constructor injection is impossible here.
        return $user instanceof User && $server instanceof Server
            && app(AccessGuard::class)->can($user, $server, AiPermission::Use);
    }

    public function getTitle(): string
    {
        return trans('minepilot::history.page.title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('minepilot::history.page.title');
    }

    public function table(Table $table): Table
    {
        $mayRead = $this->access->can($this->user(), $this->server(), AiPermission::FileRead);

        return $table
            ->query(fn () => ChangeRecord::query()->where('server_id', $this->server()->id)->with('user')->withExists('snapshots'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('minepilot::history.columns.time'))->dateTime()->sortable(),
                TextColumn::make('user.username')->label(__('minepilot::history.columns.user')),
                TextColumn::make('step_type')->label(__('minepilot::history.columns.step'))
                    ->formatStateUsing(fn ($state): string => $state->label()),
                // Paths can reveal private files, so they need the AI read permission.
                TextColumn::make('target_path')->label(__('minepilot::history.columns.path'))->visible($mayRead),
                // The stored summary contains the path, so it is shown only to users who may read that path.
                TextColumn::make('summary')->label(__('minepilot::history.columns.summary'))
                    ->formatStateUsing(fn (string $state, ChangeRecord $record): string => Str::limit($this->safeSummary($record), (int) config('minepilot.history_summary_chars'))),
                TextColumn::make('status')->label(__('minepilot::history.columns.status'))->badge()
                    ->formatStateUsing(fn ($state): string => $state->label())
                    ->color(fn (ChangeStatus $state): string => match ($state) {
                        ChangeStatus::Applied => 'success',
                        ChangeStatus::Failed => 'danger',
                        ChangeStatus::VerificationPending => 'warning',
                        ChangeStatus::RolledBack => 'gray',
                    }),
            ])
            ->recordActions([$this->viewDiffAction(), $this->rollbackAction()]);
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        $url = $this->backupsUrl();

        return $url === null ? [] : [
            Action::make('backups')->label(__('minepilot::history.page.backups_link'))->icon('tabler-archive')->url($url),
        ];
    }

    private function viewDiffAction(): Action
    {
        return Action::make('viewDiff')
            ->label(__('minepilot::history.actions.view_diff'))
            ->icon('tabler-git-compare')
            // SECURITY: a diff shows file contents, so it needs read permission for that path.
            ->visible(fn (ChangeRecord $record): bool => $record->snapshots_exists
                && $this->access->canRead($this->user(), $this->server(), (string) $record->target_path))
            ->modalHeading(fn (ChangeRecord $record): string => __('minepilot::history.diff.heading', ['summary' => $this->safeSummary($record)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('minepilot::history.actions.close'))
            ->modalContent(function (ChangeRecord $record): Htmlable {
                $view = $this->diffs->build($record);

                return new HtmlString(view('minepilot::components.diff', ['diff' => $view->diff, 'note' => $view->note])->render());
            });
    }

    /** SECURITY: the real summary only for users who may read the path; others get a path-free label. */
    private function safeSummary(ChangeRecord $record): string
    {
        $path = (string) $record->target_path;
        $mayRead = $path !== '' && $this->access->canRead($this->user(), $this->server(), $path);

        return $mayRead ? $record->summary : __('minepilot::history.columns.summary_generic', ['step' => $record->step_type->label()]);
    }

    private function rollbackAction(): Action
    {
        return Action::make('rollback')
            ->label(__('minepilot::history.actions.roll_back'))
            ->icon('tabler-arrow-back-up')
            ->color('warning')
            ->visible(fn (ChangeRecord $record): bool => $record->status !== ChangeStatus::RolledBack
                && $record->snapshots_exists
                && $this->access->can($this->user(), $this->server(), AiPermission::FileWrite))
            ->requiresConfirmation()
            ->modalHeading(__('minepilot::history.rollback.heading'))
            ->modalDescription(__('minepilot::history.rollback.description'))
            ->schema([
                Toggle::make('force')
                    ->label(__('minepilot::history.actions.force'))
                    ->helperText(__('minepilot::history.rollback.conflict_description')),
            ])
            ->action(fn (ChangeRecord $record, array $data) => $this->roll($record, (bool) ($data['force'] ?? false)));
    }

    private function roll(ChangeRecord $record, bool $force): void
    {
        try {
            $this->rollbacks->rollbackChange($record, $this->user(), $force);
            Notification::make()->title(__('minepilot::history.rollback.done'))->success()->send();
        } catch (MinePilotException $e) {
            Notification::make()->title(__('minepilot::history.rollback.failed'))->body($e->userMessage())->danger()->send();
        }
    }

    private function backupsUrl(): ?string
    {
        $resource = self::BACKUP_RESOURCE;

        return class_exists($resource) ? $resource::getUrl('index', panel: 'server', tenant: $this->server()) : null;
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }

    /** SECURITY: the user always comes from the session. */
    private function user(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }
}
