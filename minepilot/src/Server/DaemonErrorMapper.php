<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Server;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use MinePilot\Exceptions\FileTooLarge;
use MinePilot\Exceptions\GatewayFailure;
use MinePilot\Exceptions\MinePilotException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Runs a daemon call and converts any failure into a MinePilotException with a friendly message.
 * Never exposes the daemon's raw message (it may contain paths or tokens).
 */
final class DaemonErrorMapper
{
    private const HTTP_NOT_FOUND = 404;

    private const HTTP_BAD_GATEWAY = 502;

    /**
     * @template T
     *
     * @param  Closure(): T  $call
     * @param  int  $knownSize  real file size when the caller knows it (used if the daemon reports "too large")
     * @param  int  $limit  the configured read limit, for the same case
     * @return T
     */
    public function run(Closure $call, int $knownSize = 0, int $limit = 0): mixed
    {
        try {
            return $call();
        } catch (MinePilotException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw $this->map($e, $knownSize, $limit);
        }
    }

    public function map(Throwable $e, int $knownSize = 0, int $limit = 0): MinePilotException
    {
        // Pelican exceptions are matched by short name so this class has no hard import on them.
        return match (true) {
            $e instanceof TooManyRequestsHttpException => new GatewayFailure('backup_throttled', $e),
            $e instanceof ConnectionException => new GatewayFailure('unreachable', $e),
            $e instanceof RequestException => new GatewayFailure($this->reasonForStatus($e->response->status()), $e),
            class_basename($e) === 'FileSizeTooLargeException' => new FileTooLarge($knownSize, $limit, $e),
            class_basename($e) === 'FileExistsException' => new GatewayFailure('file_exists', $e),
            class_basename($e) === 'TooManyBackupsException' => new GatewayFailure('backup_limit', $e),
            default => new GatewayFailure('daemon_error', $e),
        };
    }

    private function reasonForStatus(int $status): string
    {
        return match ($status) {
            self::HTTP_NOT_FOUND => 'not_found',
            self::HTTP_BAD_GATEWAY => 'server_offline',
            default => 'daemon_error',
        };
    }
}
