<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

namespace MinePilot\Attachments;

/** The three kinds of attachment a user may add to a message. */
enum AttachmentKind: string
{
    case Text = 'text';
    case Image = 'image';
    case Zip = 'zip';
}
