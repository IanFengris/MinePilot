<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use MinePilot\Access\AccessGuard;
use MinePilot\Conversation\StatusReader;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\ServerNotSupported;

/**
 * GET /minepilot/servers/{server}/status answers {"status": idle|running|waiting_for_user|executing|failed}
 * for the signed-in user's own conversation only. Read-only. The server id in the URL is NOT trusted:
 * it must be one the user can access (404 otherwise) and the user needs the AI "use" permission (403).
 */
final class StatusController extends Controller
{
    private const HTTP_UNAUTHORIZED = 401;
    private const HTTP_FORBIDDEN = 403;
    private const HTTP_NOT_FOUND = 404;

    public function __construct(
        private readonly AccessGuard $access,
        private readonly StatusReader $reader,
    ) {
    }

    public function show(Request $request, int $server): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, self::HTTP_UNAUTHORIZED);

        // Rule 9.3: the server comes from the user's own access list, never from the id alone.
        $target = $user->accessibleServers()->whereKey($server)->first();
        abort_unless($target instanceof Server, self::HTTP_NOT_FOUND);

        try {
            $this->access->assertCanUse($user, $target);
        } catch (AccessDenied|ServerNotSupported $denied) {
            return response()->json(['message' => $denied->userMessage()], self::HTTP_FORBIDDEN);
        }

        return response()->json(['status' => $this->reader->statusFor($user->id, $target->id)->value]);
    }
}
