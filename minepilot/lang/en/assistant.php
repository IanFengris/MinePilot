<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// AI Assistant page strings: minepilot::assistant.*
return [
    'header' => [
        'model' => 'Model',
        'model_auto' => 'Auto (best fit for each step)',
        'model_option' => ':label (:tier)',
        'mode' => 'Mode',
        'mode_hint_ask' => 'Ask: the assistant can only read and answer.',
        'mode_hint_agent' => 'Agent: the assistant can propose changes that you approve.',
    ],
    'buttons' => [
        'compact' => 'Compact now',
        'summary' => 'View summary',
        'new_conversation' => 'New conversation',
        'new_conversation_confirm' => 'Start a new conversation? The current one and its attachments will be deleted.',
        'stop' => 'Stop',
        'send' => 'Send',
        'attach' => 'Attach',
        'pick_file' => 'Pick from server files',
        'preview' => 'Preview shared data',
        'close' => 'Close',
        'dashboard_show' => 'Show activity',
        'dashboard_hide' => 'Hide activity',
        'remove_attachment' => 'Remove attachment',
    ],
    'status' => [
        'label' => 'Status',
    ],
    'messages' => [
        'empty' => 'Ask a question about this server, or describe what you want to change.',
        'list_label' => 'Conversation',
        'attachments' => ':count attachment|:count attachments',
        'sources' => 'Sources',
        'you' => 'You',
        'assistant' => 'Assistant',
    ],
    'composer' => [
        'label' => 'Message',
        'placeholder' => 'Write a message. Enter sends, Shift+Enter adds a new line.',
        'drop_hint' => 'Drop files here to attach them',
        'uploading' => 'Uploading…',
        'no_connection' => 'Connect an AI account to start chatting.',
        'busy' => 'The assistant is working. You can send the next message when it is done.',
        'attachments' => 'Attachments',
    ],
    'read' => [
        'title' => 'The assistant wants to read files',
        'reason' => 'Reason',
        'paths' => 'Files and folders',
        'whole_server' => 'The whole server folder',
        'whole_server_warning' => 'This includes every file you may read on this server.',
        'confirm_whole_server' => 'Allow the assistant to read the whole server folder?',
    ],
    'plan' => [
        'heading' => 'Proposed plan: :title',
        'steps' => 'Steps',
        'risk' => 'Highest risk',
        'reviewer_notes' => 'Reviewer notes',
        'exclusions' => 'Excluded from this plan',
        'diff' => 'Show changes',
        'no_steps' => 'This plan has no steps.',
        'ask_mode' => 'The conversation is in Ask mode, so this plan cannot be approved.',
        'hint' => 'To change the plan, write what you want different in the message box below.',
        'step' => 'Step :index',
    ],
    'mode_switch' => [
        'title' => 'The assistant suggests switching mode',
        'body' => 'It asks to switch to :mode mode so it can propose changes. Nothing is changed until you approve a plan.',
        'reason' => 'Reason',
        'accept' => 'Accept',
        'stay' => 'Stay in Ask mode',
    ],
    'summary' => [
        'title' => 'Conversation summary',
        'empty' => 'The conversation has not been compacted yet, so there is no summary.',
        'note' => 'This is what the assistant remembers of the older messages. It is read-only.',
    ],
    'picker' => [
        'title' => 'Pick a file from the server',
        'root' => 'Server folder',
        'up' => 'Up one folder',
        'empty' => 'No folders or text files here.',
        'error' => 'This folder cannot be listed.',
        'size' => ':size bytes',
    ],
    'preview' => [
        'title' => 'Shared data',
        'intro' => 'This is exactly what the assistant receives from your attachments. Secrets are already hidden.',
        'empty' => 'No attachments are part of the conversation.',
        'kind' => 'Type: :kind',
    ],
    'exclusions' => [
        'title' => 'Excluded paths',
        'help' => 'The assistant must not read or change these files and folders. Patterns such as *.yml work too.',
        'empty' => 'Nothing is excluded.',
        'label' => 'Path or pattern to exclude',
        'add' => 'Exclude',
        'remove' => 'Remove',
        'clear' => 'Clear all',
        'clear_confirm' => 'Remove every exclusion? The assistant may then read and propose changes to these paths again.',
    ],
    'banners' => [
        'no_connection' => 'No AI account is connected. Connect one before you chat.',
        'open_connections' => 'Open AI Connections',
        'wings_old' => 'This node runs Wings :version. Wings :recommended or newer is recommended.',
    ],
    'notifications' => [
        'compacted' => 'The older messages were summarised.',
        'nothing_to_do' => 'There is nothing to compact yet.',
        'failed' => 'The conversation could not be compacted. Nothing was changed. Try again.',
        'attach_limit' => 'You can attach at most :limit files to one message. The others were not attached.',
        'uploads_failed' => 'Some files were not attached',
    ],
];
