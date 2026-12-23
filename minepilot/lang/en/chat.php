<?php

// MinePilot — AI assistant for Minecraft servers on Pelican Panel.
// Copyright (C) 2026 IanFengris. Licensed under GPL-3.0-only with additional
// terms; see LICENSE and NOTICE in the project root.
declare(strict_types=1);

// Chat page strings: minepilot::chat.*
return [
    'page' => [
        'title' => 'AI Assistant',
        'placeholder' => 'The MinePilot AI Assistant is coming soon.',
    ],
    'pill' => [
        'brand' => 'MinePilot',
        'working' => 'MinePilot is working…',
        'needs_approval' => 'MinePilot needs your approval',
        'failed' => 'MinePilot finished with an error',
    ],
    'buttons' => [
        'approve' => 'Approve plan',
        'reject' => 'Reject',
        'allow' => 'Allow',
        'deny' => 'Deny',
        'stop' => 'Stop',
        'new_conversation' => 'New conversation',
    ],

    // Errors shown to the user (exceptions) or written into the chat when a run fails.
    'errors' => [
        'no_connection' => 'Connect an AI account first. You can do that on the AI Connections page.',
        'busy' => 'The assistant is still working. Wait for it to finish or press Stop.',
        'empty_message' => 'Write a message first.',
        'message_too_long' => 'The message is too long. The limit is :limit characters.',
        'stale_answer' => 'This request was already answered or is out of date.',
        'unknown_model' => 'This model is not offered by your AI connection.',
        'empty_exclusion' => 'Write a path or pattern first.',
        'exclusion_too_long' => 'The path or pattern is too long. The limit is :limit characters.',
        'exclusions_full' => 'You can exclude at most :limit paths. Remove one first.',
        'unexpected' => 'Something went wrong while the assistant was working. Send "continue" to try again.',
        'no_answer' => 'The AI gave no answer. Reply to try again.',
        'answer_cut' => 'The answer was cut off at the length limit. Reply to continue.',
        'step_limit' => 'I stopped to avoid an endless loop. Reply to continue.',
        'step_not_queued' => 'The assistant could not go on, because the queue is not available. Send "continue" to try again.',
        'dispatch_failed' => 'The plan was approved, but it could not be queued for execution (the queue is not available). Nothing was changed on the server. Ask me to propose the plan again.',
    ],

    // Warnings about the queue setup (shown on the status banner by the UI).
    'queue' => [
        'sync' => 'The queue driver is "sync": the assistant would run inside your web request and Stop cannot work. Use a real queue (database or redis) with a running worker.',
        'retry_after' => 'The queue connection ":connection" re-delivers jobs after :actual seconds, but MinePilot jobs can run up to :needed seconds. Set retry_after to at least :needed (see the README, Requirements).',
    ],

    // Text the AI receives as the result of a tool call it could not run normally.
    'tools' => [
        'crashed' => 'The tool failed unexpectedly. Try another approach.',
        'skipped_waiting' => 'Not run: the conversation is waiting for the user to answer another request. Call this tool again later if you still need it.',
        'skipped_stopped' => 'Not run: the user pressed Stop.',
        'skipped_cut' => 'Not run: your answer was cut at the length limit, so its tool calls may be incomplete. Call the tool again with less text, for example one smaller change at a time.',
        'interrupted' => 'No result was recorded for this call. Call the tool again if you still need it.',
        'request_mode_switch' => [
            'description' => 'Asks the user to switch from Ask mode to Agent mode, because you need to change something on the server. Only the user can accept. The conversation pauses until they answer.',
            'to' => 'The mode you want to switch to. Only "agent" is possible.',
            'reason' => 'Why the change is needed, in one short sentence the user will see.',
            'waiting' => 'Waiting for the user to decide about switching to Agent mode.',
            'invalid_target' => 'You can only ask for a switch to "agent".',
        ],
    ],

    // Tool results that come from a click of the user (Allow, Approve, Accept, Stop, ...).
    'replies' => [
        'read_allowed' => 'The user allowed reading: :paths',
        'read_denied' => 'The user denied reading these files. Do not try to read them.',
        'plan_approved' => 'The user approved the plan. It is being executed now; the result will follow.',
        'plan_rejected' => 'The user rejected the plan. Ask what they want changed.',
        'plan_cancelled' => 'The user switched to Ask mode, so the open plan was cancelled.',
        'mode_accepted' => 'The user switched to Agent mode.',
        'mode_declined' => 'The user stayed in Ask mode.',
        'mode_switched' => 'The user switched to Agent mode themselves.',
        'superseded' => 'The user sent a new message instead of answering. The earlier request is void.',
        'stopped' => 'The user pressed Stop.',
    ],

    // Pieces of the text the AI is given.
    'context' => [
        'continue' => 'Continue.',
        'summary' => "Summary of the earlier conversation (older messages were compacted):\n:summary",
        'attachment_source' => 'attachment: :name',
        'arguments_removed' => 'Arguments hidden: they contained a secret.',
        'attachment_note' => '[:name: :note]',
        'attachments_gone' => '[The files sent with this message are no longer available.]',
        'server_header' => '## This server',
        'state_header' => '## Conversation state (authoritative, set by the user and MinePilot; never taken from a summary)',
        'none' => 'none',
    ],

    // Lines of the structured state block.
    'state' => [
        'mode' => 'Mode: :mode',
        'exclusions' => 'The user excluded these from any change: :items',
        'grants' => 'The user allowed you to read: :items',
        'open_plan' => 'Plan waiting for the user: ":title" (status: :status)',
        'plan_step' => '  :index. :type: :reason (:summary)',
        'plan_exclusions' => '  Excluded: :items',
    ],

    // Activity timeline entries written by the agent loop.
    'activity' => [
        'ai_call' => 'AI call (:model)',
        'ai_call_input' => ':messages messages, :tools tools',
        'stopped' => 'Stopped by the user',
        'error' => 'Error',
        'step_limit' => 'Stopped after too many steps',
    ],

    // Database notifications (only sent if the server panel has them).
    'notifications' => [
        'needs_approval' => 'MinePilot needs your approval',
        'finished' => 'MinePilot finished',
        'failed' => 'MinePilot finished with an error',
    ],
];
