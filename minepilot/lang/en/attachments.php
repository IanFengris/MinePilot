<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Attachment strings: minepilot::attachments.*
return [
    'errors' => [
        'no_file' => 'No file was sent.',
        'upload_failed' => 'The upload failed. Try again.',
        'unsupported_type' => 'This file type is not supported. Use text or config files, images (png, jpg, webp, gif) or zip.',
        'mime_mismatch' => 'The file content does not match its file type.',
        'too_large' => 'The file is too large (:size bytes, limit :limit bytes).',
        'too_many' => 'Too many attachments (limit :limit).',
        'quota_exceeded' => 'You have reached the storage limit for attachments (:limit bytes). Start a new conversation or wait until old attachments expire.',
        'not_found' => 'That attachment was not found.',
        'unsafe_entry' => 'This zip entry name is not allowed.',
        'unreadable' => 'The file could not be read.',
        'entry_not_text' => 'Only text entries of a zip can be read.',
    ],
    'kinds' => [
        'text' => 'Text',
        'image' => 'Image',
        'zip' => 'Zip archive',
    ],
    'notes' => [
        'truncated' => '[truncated after :limit bytes]',
        'truncated_start' => '[only the last :limit bytes are shown]',
        'image_skipped' => 'This model cannot see images, so the image is not sent.',
        'image_sent' => 'The image is sent to the model.',
        'zip_header' => 'Zip contents (names and sizes only, nothing is extracted):',
    ],
];
