<?php

namespace App\Telegram\Commands;

use App\Telegram\Conversations\AddUserConversation;
use App\Telegram\Support\AdminGate;
use Telegram\Bot\Commands\Command;

/**
 * Handles the /adduser command.
 *
 * Only starts the guided flow; the field-by-field questions are asked by
 * {@see AddUserConversation}, which owns the state between updates.
 */
class AddUserCommand extends Command
{
  /**
   * @var string Command name used by Telegram (without the leading slash).
   */
  protected string $name = 'adduser';

  /**
   * @var string Description shown by the built-in /help command.
   */
  protected string $description = 'Create a new application user';

  public function __construct(
    private AddUserConversation $conversation,
    private AdminGate $gate,
  ) {
  }

  /**
   * Gate the command, then start asking for the user's fields.
   */
  public function handle(): void
  {
    $message = $this->update->getMessage();
    $chatId = (int) data_get($message->get('chat'), 'id');
    $userId = (int) data_get($message->get('from'), 'id');

    if (! $this->gate->allows($this->update)) {
      $this->replyWithMessage([
        'text' => AdminGate::DENIED_MESSAGE,
        'parse_mode' => 'HTML',
      ]);

      return;
    }

    if ($this->conversation->isActive($chatId)) {
      $this->replyWithMessage([
        'text' => 'An add-user request is already in progress. Send /cancel to abort.',
      ]);

      return;
    }

    $this->conversation->start($this->telegram, $chatId, $userId);
  }
}
