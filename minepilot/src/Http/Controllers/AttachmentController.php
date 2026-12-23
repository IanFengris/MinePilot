<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use MinePilot\Access\AccessGuard;
use MinePilot\Attachments\AttachmentService;
use MinePilot\Attachments\AttachmentValidator;
use MinePilot\Attachments\Exceptions\InvalidAttachment;
use MinePilot\Exceptions\AccessDenied;
use MinePilot\Exceptions\ServerNotSupported;

/**
 * POST /minepilot/servers/{server}/attachments. Takes "files[]" (or "file"), answers the stored attachments.
 * The server id in the URL is NOT trusted: it must be a server the signed-in user can access (404 otherwise),
 * and the user needs the AI "use" permission on it.
 */
final class AttachmentController extends Controller
{
    private const HTTP_UNAUTHORIZED = 401;
    private const HTTP_FORBIDDEN = 403;
    private const HTTP_NOT_FOUND = 404;
    private const HTTP_CONFLICT = 409;
    private const HTTP_CREATED = 201;
    private const HTTP_UNPROCESSABLE = 422;

    public function __construct(
        private readonly AccessGuard $access,
        private readonly AttachmentService $attachments,
        private readonly AttachmentValidator $validator,
    ) {
    }

    public function store(Request $request, int $server): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, self::HTTP_UNAUTHORIZED);

        // Rule 9.3: the server comes from the user's own access list, never from the id alone.
        $target = $user->accessibleServers()->whereKey($server)->first();
        abort_unless($target instanceof Server, self::HTTP_NOT_FOUND);
        abort_if($target->isInConflictState(), self::HTTP_CONFLICT);

        try {
            $this->access->assertCanUse($user, $target);
        } catch (AccessDenied|ServerNotSupported $denied) {
            return response()->json(['message' => $denied->userMessage()], self::HTTP_FORBIDDEN);
        }

        $stored = [];
        $errors = [];

        try {
            $files = $this->uploadedFiles($request);
            $this->validator->assertBatch(count($files));
        } catch (InvalidAttachment $invalid) {
            return response()->json(['attachments' => [], 'errors' => [$invalid->userMessage()]], self::HTTP_UNPROCESSABLE);
        }

        foreach ($files as $file) {
            try {
                $stored[] = $this->attachments->store($user, $target, $file)->toArray();
            } catch (InvalidAttachment $invalid) {
                $errors[] = $file->getClientOriginalName().': '.$invalid->userMessage();
            }
        }

        return response()->json(
            ['attachments' => $stored, 'errors' => $errors],
            $stored === [] ? self::HTTP_UNPROCESSABLE : self::HTTP_CREATED,
        );
    }

    /**
     * @return non-empty-list<UploadedFile>
     *
     * @throws InvalidAttachment when no file came with the request
     */
    private function uploadedFiles(Request $request): array
    {
        $files = array_values(array_filter(
            [...Arr::wrap($request->file('files')), ...Arr::wrap($request->file('file'))],
            static fn (mixed $file): bool => $file instanceof UploadedFile,
        ));

        return $files === [] ? throw new InvalidAttachment(InvalidAttachment::NO_FILE) : $files;
    }
}
