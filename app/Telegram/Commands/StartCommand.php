<?php

namespace App\Telegram\Commands;

use Telegram\Bot\Commands\Command;

/**
 * Handles the /start command.
 *
 * Sends a short welcome message and points the user to /help. The SDK's
 * command bus resolves this class because it is registered in
 * config/telegram.php.
 */
class StartCommand extends Command
{
  /**
   * @var string Command name used by Telegram (without the leading slash).
   */
  protected string $name = 'start';

  /**
   * @var string[] Extra names that trigger the same command.
   */
  protected array $aliases = ['begin'];

  /**
   * @var string Description shown by the built-in /help command.
   */
  protected string $description = 'Start interacting with the bot';

  /**
   * Reply to the user with a welcome message.
   */
  public function handle(): void
  {
    $this->replyWithMessage([
      'text' => "👋 <b>Welcome!</b>\n\n"
        ."I am a Telegram bot built with Laravel and long polling.\n\n"
        ."Send /help to see the available commands.",
      'parse_mode' => 'HTML',
    ]);
  }
}
