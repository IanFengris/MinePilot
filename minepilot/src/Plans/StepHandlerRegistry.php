<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Plans;

use Illuminate\Contracts\Container\Container;
use MinePilot\Enums\StepType;
use MinePilot\Plans\Contracts\StepHandler;
use MinePilot\Plans\Exceptions\InvalidPlan;
use MinePilot\Plans\StepHandlers\ArchiveExtractHandler;
use MinePilot\Plans\StepHandlers\BackupCreateHandler;
use MinePilot\Plans\StepHandlers\BackupRestoreHandler;
use MinePilot\Plans\StepHandlers\ConsoleCommandHandler;
use MinePilot\Plans\StepHandlers\ContentInstallHandler;
use MinePilot\Plans\StepHandlers\ContentRemoveHandler;
use MinePilot\Plans\StepHandlers\FileCreateHandler;
use MinePilot\Plans\StepHandlers\FileDeleteHandler;
use MinePilot\Plans\StepHandlers\FileRenameHandler;
use MinePilot\Plans\StepHandlers\FileWriteHandler;
use MinePilot\Plans\StepHandlers\PowerHandler;

/**
 * Maps every StepType to its StepHandler (plan 2.8 recipe: add a case, a handler and a line here).
 * Handlers are built lazily, so a problem in one handler's dependencies cannot break the others.
 */
final class StepHandlerRegistry
{
    /** @var array<string, class-string<StepHandler>> keyed by StepType value */
    public const HANDLERS = [
        StepType::FileWrite->value => FileWriteHandler::class,
        StepType::FileCreate->value => FileCreateHandler::class,
        StepType::FileDelete->value => FileDeleteHandler::class,
        StepType::FileRename->value => FileRenameHandler::class,
        StepType::ArchiveExtract->value => ArchiveExtractHandler::class,
        StepType::ConsoleCommand->value => ConsoleCommandHandler::class,
        StepType::Power->value => PowerHandler::class,
        StepType::BackupCreate->value => BackupCreateHandler::class,
        StepType::BackupRestore->value => BackupRestoreHandler::class,
        StepType::ContentInstall->value => ContentInstallHandler::class,
        StepType::ContentRemove->value => ContentRemoveHandler::class,
    ];

    /** @var array<string, StepHandler> */
    private array $built = [];

    public function __construct(private readonly Container $container)
    {
    }

    /** @throws InvalidPlan when no handler exists for the type */
    public function get(StepType $type): StepHandler
    {
        $class = self::HANDLERS[$type->value] ?? throw new InvalidPlan('unknown_step_type', ['type' => $type->value]);

        return $this->built[$type->value] ??= $this->container->make($class);
    }
}
