<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mail\JmapInboxQuery;
use App\Services\Mail\JmapOwnerActionTransport;
use App\Services\Mail\MailEngineAccessPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use UnexpectedValueException;

final class JmapOwnerMessageActionController
{
    public function __invoke(
        Request $request,
        MailEngineAccessPolicy $access,
        JmapOwnerActionTransport $transport,
    ): JsonResponse {
        $headers = ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache'];
        $actor = $request->user();
        $ownerId = config('kmj-mail-engine.pilot_owner_id');

        if (! $actor instanceof User
            || ! $access->allows($actor, 'mail.admin')
            || $actor->customerProfile()->exists()
            || config('kmj-mail-engine.pilot_enabled') !== true
            || ! is_int($ownerId) || $ownerId <= 0
            || $actor->getKey() !== $ownerId) {
            return response()->json(['status' => 'unavailable'], 403, $headers);
        }

        $input = $request->except('_token');
        if (array_diff(array_keys($input), ['action', 'folder', 'ids']) !== []) {
            return response()->json(['status' => 'invalid_input'], 422, $headers);
        }

        $action = $input['action'] ?? null;
        $folder = $input['folder'] ?? 'inbox';
        $ids = $input['ids'] ?? null;

        if (! is_string($action) || ! in_array($action, JmapOwnerActionTransport::ACTIONS, true)) {
            return response()->json(['status' => 'invalid_action'], 422, $headers);
        }

        if (! is_string($folder) || ! in_array($folder, JmapInboxQuery::FOLDERS, true)) {
            return response()->json(['status' => 'invalid_folder'], 422, $headers);
        }

        if ($action === 'delete_forever' && $folder !== 'trash') {
            return response()->json(['status' => 'trash_required'], 422, $headers);
        }

        if (! is_array($ids) || ! array_is_list($ids) || $ids === [] || count($ids) > 40) {
            return response()->json(['status' => 'invalid_ids'], 422, $headers);
        }

        $validatedIds = [];
        foreach ($ids as $id) {
            if (! is_string($id) || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) !== 1
                || in_array($id, $validatedIds, true)) {
                return response()->json(['status' => 'invalid_ids'], 422, $headers);
            }
            $validatedIds[] = $id;
        }

        $current = User::query()->find($ownerId);
        if (! $current instanceof User || ! $access->allows($current, 'mail.admin')) {
            return response()->json(['status' => 'unavailable'], 403, $headers);
        }

        $username = config('kmj-mail-engine.pilot_username');
        $token = config('kmj-mail-engine.pilot_access_token');
        if (! is_string($username) || strlen($username) > 254
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,63}@kmjtechno\.com\z/D', $username) !== 1
            || ! is_string($token) || $token === '') {
            return response()->json(['status' => 'unavailable'], 503, $headers);
        }

        try {
            $result = $transport->apply($username, $token, $action, $folder, $validatedIds);
        } catch (UnexpectedValueException) {
            return response()->json(['status' => 'invalid_action'], 422, $headers);
        } catch (RuntimeException) {
            return response()->json(['status' => 'unavailable'], 503, $headers);
        }

        return response()->json(['status' => 'ok', 'result' => $result], 200, $headers);
    }
}
