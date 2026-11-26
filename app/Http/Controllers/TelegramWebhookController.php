<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    /**
     * Handle an incoming Telegram webhook update
     */
    public function __invoke(Request $request): JsonResponse
    {
        $configuredSecret = config('telegram.webhook_secret');
        $providedSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if (
            ! is_string($configuredSecret)
            || $configuredSecret === ''
            || ! is_string($providedSecret)
            || ! hash_equals($configuredSecret, $providedSecret)
        ) {
            abort(Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'update_id' => ['required', 'integer'],
        ]);

        Log::info('Telegram update received.', [
            'update_id' => $validated['update_id'],
            'message_text' => $request->input('message.text'),
        ]);

        return response()->json(['ok' => true]);
    }
}
