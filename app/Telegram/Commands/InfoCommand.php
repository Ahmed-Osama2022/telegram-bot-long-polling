<?php

namespace App\Telegram\Commands;

use Telegram\Bot\Commands\Command;
use Throwable;

/**
 * Handles the /info command.
 *
 * Returns the bot identity (resolved through the Telegram API) and the list of
 * commands the bot answers. The class only runs when it is registered in
 * config/telegram.php: the SDK command bus knows nothing about classes it was
 * not told about, so an unregistered command never fires (see README).
 */
class InfoCommand extends Command
{
  /**
   * @var string Command name used by Telegram (without the leading slash).
   */
  protected string $name = 'info';

  /**
   * @var string Description shown by the built-in /help command.
   */
  protected string $description = 'Show information about this bot';

  /**
   * Reply with the bot identity and its available commands.
   *
   * The identity comes from `getMe()`, which is a network call: a failure is
   * turned into a friendly message instead of silence, because the polling loop
   * would otherwise only log the exception and keep going.
   */
  public function handle(): void
  {
    try {
      $me = $this->telegram->getMe();
    } catch (Throwable $e) {
      report($e);

      $this->replyWithMessage([
        'text' => '⚠️ Could not reach Telegram right now. Please try again in a moment.',
      ]);

      return;
    }

    $name = e($me->get('first_name', 'Telegram bot'));
    $username = $me->get('username');
    $handle = is_string($username) && $username !== '' ? '@'.e($username) : 'n/a';

    $text = "🤖 <b>{$name}</b> ({$handle})\n"
      .'Bot ID: <code>'.$me->get('id')."</code>\n\n"
      ."Available commands:\n"
      ."/start — welcome message\n"
      ."/info — this message\n"
      ."/status — bot status\n"
      .'/help — list commands';

    $this->replyWithMessage([
      'text' => $text,
      'parse_mode' => 'HTML',
    ]);
  }
}
