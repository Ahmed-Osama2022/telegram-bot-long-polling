<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Telegram\OffsetStore;
use Illuminate\Http\JsonResponse;

/**
 * Exposes the local state of the Telegram long-polling bot.
 *
 * Deliberately does not call the Telegram API and never returns the bot token,
 * so it stays fast and safe to hit from a monitoring probe.
 */
class TelegramStatusController extends Controller
{
  /**
   * Return the bot configuration state and the last stored update offset.
   */
  public function __invoke(OffsetStore $offsets): JsonResponse
  {
    $bot = (string) config('telegram.default', 'default');

    return response()->json([
      'configured' => filled(config("telegram.bots.{$bot}.token")),
      'bot' => $bot,
      'offset' => $offsets->get(),
      'timeout' => (int) config('telegram.polling.timeout'),
      'allowed_updates' => config('telegram.polling.allowed_updates'),
    ]);
  }
}
