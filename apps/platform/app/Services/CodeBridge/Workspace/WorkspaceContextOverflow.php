<?php

declare(strict_types=1);

namespace App\Services\CodeBridge\Workspace;

use RuntimeException;

/**
 * The complete task history cannot be carried to the next model.
 * Never drop earlier turns or fabricate a summary as if it were complete.
 */
final class WorkspaceContextOverflow extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('CONTEXT_CHECKPOINT_REQUIRED');
    }
}
