<?php

namespace App\Telegram\Commands;

use Telegram\Bot\Commands\Command;

/**
 * Handles the /status command.
 *
 * Reports basic bot information returned by the Telegram Bot API. This is
 * useful to verify that the configured token is valid.
 */
class StatusCommand extends Command
{
  /**
   * @var string Command name used by Telegram (without the leading slash).
   */
  protected string $name = 'status';

  /**
   * @var string Description shown by the built-in /help command.
   */
  protected string $description = 'Show bot status information';

  /**
   * Ask Telegram for the bot profile and reply with the result.
   */
  public function handle(): void
  {
    $me = $this->telegram->getMe();

    $this->replyWithMessage([
      'text' => "🤖 <b>Bot status</b>\n\n"
        .'Name: @'.e($me->username ?? 'unknown')."\n"
        .'ID: '.e((string) ($me->id ?? 'unknown'))."\n"
        .'Checked at: '.now()->toDateTimeString(),
      'parse_mode' => 'HTML',
    ]);
  }
}
