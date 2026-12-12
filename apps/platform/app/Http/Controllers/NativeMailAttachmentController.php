<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mail\MailEngineAccessPolicy;
use App\Services\Mail\NativeMailService;
use App\Services\Mail\PrivateDraftAttachmentStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class NativeMailAttachmentController
{
    public function __construct(
        private readonly MailEngineAccessPolicy $access,
        private readonly NativeMailService $mail,
        private readonly PrivateDraftAttachmentStore $attachments,
    ) {}

    public function index(Request $request, string $portal, int $message): JsonResponse
    {
        $items = $this->attachments->list($this->actor($request, $portal), $message);

        return response()->json([
            'attachments' => $items,
            'manifest' => PrivateDraftAttachmentStore::manifest($items),
        ], 200, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function upload(Request $request, string $portal, int $message): JsonResponse
    {
        $user = $this->actor($request, $portal);
        abort_unless(config('kmj-mail-attachments.intake_enabled') === true, 503);
        $input = $request->validate([
            'client_key' => ['required', 'uuid'],
            'file' => ['required', 'file', 'max:8192'],
        ]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile && $file->isValid(), 422);
        $bytes = $file->get();
        abort_unless(is_string($bytes), 422);

        return response()->json([
            'attachment' => $this->attachments->add($user, $message, (string) $input['client_key'], $file->getClientOriginalName(), $bytes),
        ], 200, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function submittedIndex(Request $request, string $portal, int $message): JsonResponse
    {
        return response()->json([
            'attachments' => $this->attachments->submittedList($this->actor($request, $portal), $message),
        ], 200, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function submittedDownload(Request $request, string $portal, int $message, string $attachment): Response
    {
        return $this->binary($this->attachments->submittedDownload($this->actor($request, $portal), $message, $attachment));
    }

    public function download(Request $request, string $portal, int $message, string $attachment): Response
    {
        return $this->binary($this->attachments->download($this->actor($request, $portal), $message, $attachment));
    }

    /** @param  array{name:string,mime:string,bytes:string}  $file */
    private function binary(array $file): Response
    {
        $fallback = 'attachment.'.strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        return response($file['bytes'], 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file['name'], $fallback),
            'Content-Length' => (string) strlen($file['bytes']),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function remove(Request $request, string $portal, int $message, string $attachment): JsonResponse
    {
        $this->attachments->remove($this->actor($request, $portal), $message, $attachment);

        return response()->json(['removed' => true], 200, ['Cache-Control' => 'private, no-store']);
    }

    private function actor(Request $request, string $portal): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($portal === 'operator') {
            $this->access->require($user, 'mail.admin');
        } elseif ($portal === 'team') {
            abort_unless($this->mail->staffAllowed($user), 403);
        } else {
            abort(404);
        }

        return $user;
    }
}
