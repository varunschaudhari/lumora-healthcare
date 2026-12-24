<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * "Stay signed in" in the idle warning: any request restarts the
 * 15-minute idle timer, so this only needs to answer.
 */
class KeepAliveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
