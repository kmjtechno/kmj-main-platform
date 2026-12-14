<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mail\JmapInboxQuery;
use App\Services\Mail\JmapOwnerPilot;
use App\Services\Mail\MailEngineAccessPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class JmapOwnerInboxController
{
    public function __invoke(Request $request, MailEngineAccessPolicy $access, JmapOwnerPilot $pilot): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache'];
        $actor = $request->user();
        if (! $actor instanceof User || ! $access->allows($actor, 'mail.admin')
            || $actor->customerProfile()->exists()
            || config('kmj-mail-engine.pilot_enabled') !== true
            || $actor->getKey() !== config('kmj-mail-engine.pilot_owner_id')) {
            return response()->json(['status' => 'unavailable'], 403, $headers);
        }

        // Only a bounded page position and fixed semantic folder role are accepted.
        // The authenticated server response determines the actual mailbox ID.
        $input = $request->except('_token');
        $position = array_key_exists('position', $input) ? $input['position'] : 0;
        if (array_diff(array_keys($input), ['position', 'folder']) !== []
            || ! is_int($position) || $position < 0 || $position > 40000) {
            return response()->json(['status' => 'invalid_position'], 422, $headers);
        }

        $folder = array_key_exists('folder', $input) ? $input['folder'] : 'inbox';
        if (! is_string($folder) || ! in_array($folder, JmapInboxQuery::FOLDERS, true)) {
            return response()->json(['status' => 'invalid_folder'], 422, $headers);
        }

        try {
            $summary = $pilot->inboxSummary($actor, $position, $folder);
        } catch (RuntimeException) {
            // Never log or return the underlying provider response or credential.
            return response()->json(['status' => 'unavailable'], 503, $headers);
        }

        return response()->json(['status' => 'available', 'folder' => $folder, 'inbox' => $summary], 200, $headers);
    }
}
