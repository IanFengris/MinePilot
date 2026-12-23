<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Web;

use MinePilot\Exceptions\WebFetchFailed;
use Psr\Http\Message\StreamInterface;

/** Reads a response stream chunk by chunk and aborts as soon as it exceeds the size cap. */
final class BoundedBodyReader
{
    private const CHUNK_BYTES = 8192;

    /** @throws WebFetchFailed 'too_large' when the body is bigger than $maxBytes */
    public function read(StreamInterface $stream, int $maxBytes): string
    {
        $body = '';
        while (! $stream->eof()) {
            $body .= $stream->read(self::CHUNK_BYTES);
            if (strlen($body) > $maxBytes) {
                $stream->close();

                throw new WebFetchFailed('too_large', 'Response exceeds the size limit');
            }
        }

        return $body;
    }
}
