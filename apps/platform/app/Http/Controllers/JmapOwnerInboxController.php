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

        // Preview selection is a bounded page index and stale-selection witness.
        // The authenticated server query determines the actual message and mailbox IDs.
        $input = $request->except('_token');
        $position = array_key_exists('position', $input) ? $input['position'] : 0;
        if (array_diff(array_keys($input), ['position', 'folder', 'preview_index', 'expected_id']) !== []
            || ! is_int($position) || $position < 0 || $position > 40000) {
            return response()->json(['status' => 'invalid_position'], 422, $headers);
        }

        $folder = array_key_exists('folder', $input) ? $input['folder'] : 'inbox';
        if (! is_string($folder) || ! in_array($folder, JmapInboxQuery::FOLDERS, true)) {
            return response()->json(['status' => 'invalid_folder'], 422, $headers);
        }

        $preview = array_key_exists('preview_index', $input) || array_key_exists('expected_id', $input);
        $index = $input['preview_index'] ?? null;
        $expectedId = $input['expected_id'] ?? null;
        if ($preview && (! is_int($index) || $index < 0 || $index >= JmapInboxQuery::PAGE_SIZE
            || ! is_string($expectedId) || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $expectedId) !== 1)) {
            return response()->json(['status' => 'invalid_selection'], 422, $headers);
        }

        try {
            if ($preview && is_int($index) && is_string($expectedId)) {
                $message = $pilot->messagePreview($actor, $position, $folder, $index, $expectedId);

                return response()->json(['status' => 'available', 'folder' => $folder, 'message' => $message], 200, $headers);
            }

            $summary = $pilot->inboxSummary($actor, $position, $folder);
        } catch (RuntimeException) {
            // Never log or return the underlying provider response or credential.
            return response()->json(['status' => 'unavailable'], 503, $headers);
        }

        return response()->json(['status' => 'available', 'folder' => $folder, 'inbox' => $summary], 200, $headers);
    }
}
