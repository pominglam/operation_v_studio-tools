<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Services\EventRsvp\Exceptions\EventRsvpChangesLockedException;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use Illuminate\Http\JsonResponse;

trait HandlesEventRsvpExceptions
{
    protected function eventRsvpErrorResponse(EventRsvpException $exception): JsonResponse
    {
        $status = $exception instanceof EventRsvpChangesLockedException ? 423 : 422;

        return response()->json(['message' => $exception->getMessage()], $status);
    }
}
