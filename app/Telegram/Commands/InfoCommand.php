<?php

namespace App\Telegram\Commands;

use App\Telegram\Support\AdminGate;
use Telegram\Bot\Commands\Command;
use Throwable;

/**
 * Handles the /info command.
 *
 * Returns the bot identity (resolved through the Telegram API), the identity of
 * the sender (user ID / chat ID, needed to be granted admin access) and the list
 * of commands the bot answers. The class only runs when it is registered in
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
  protected string $description = 'Show bot information and your Telegram user ID';

  public function __construct(private AdminGate $gate)
  {
  }

  /**
   * Reply with the bot identity, the sender identity and the available commands.
   *
   * The bot identity comes from `getMe()`, which is a network call: a failure is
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

    $message = $this->update->getMessage();
    $userId = data_get($message->get('from'), 'id');
    $chatId = data_get($message->get('chat'), 'id');
    $chatType = (string) data_get($message->get('chat'), 'type', 'unknown');

    $text = "🤖 <b>{$name}</b> ({$handle})\n"
      .'Bot ID: <code>'.$me->get('id')."</code>\n\n"
      ."👤 <b>You</b>\n"
      .'User ID: <code>'.($userId ?? 'n/a')."</code>\n"
      .'Chat ID: <code>'.($chatId ?? 'n/a')."</code>\n"
      .'Chat type: '.e($chatType)."\n\n"
      .$this->accessLine()."\n\n"
      ."Available commands:\n"
      ."/start — welcome message\n"
      ."/info — this message\n"
      ."/status — bot status\n"
      ."/users — list users (admins)\n"
      ."/adduser — create a user (admins)\n"
      .'/help — list commands';

    $this->replyWithMessage([
      'text' => $text,
      'parse_mode' => 'HTML',
    ]);
  }

  /**
   * Describe whether the sender may run admin commands.
   *
   * The permission is granted per Telegram **user ID** (not chat ID), because
   * the same person can talk to the bot from different chats.
   */
  private function accessLine(): string
  {
    $admins = config('telegram.admin_ids', []);

    if (! is_array($admins) || $admins === []) {
      return '🔑 Admin access: ⚠️ allow-list not configured — everyone is allowed.';
    }

    if ($this->gate->allows($this->update)) {
      return '🔑 Admin access: ✅ granted.';
    }

    return "🔑 Admin access: ❌ not granted.\n"
      .'Send the <b>User ID</b> above to the bot admin and ask them to add it to '
      .'<code>TELEGRAM_ADMIN_IDS</code> in <code>.env</code>.';
  }
}
