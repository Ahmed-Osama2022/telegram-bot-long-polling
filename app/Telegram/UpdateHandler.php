<?php

namespace App\Telegram;

use App\Telegram\Conversations\AddUserConversation;
use Illuminate\Support\Collection;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;

/**
 * Turns a single Telegram update into zero or more outgoing replies.
 *
 * This class is deliberately unaware of how updates arrive. The long-polling
 * command (or a future webhook controller) only has to deliver the update and
 * let this handler decide what to do.
 */
class UpdateHandler
{
  public function __construct(private AddUserConversation $addUser)
  {
  }

  /**
   * Handle one update using the given bot instance.
   */
  public function handle(Api $telegram, Update $update): void
  {
    // Inline keyboards and other interactive elements arrive as callback
    // queries. Telegram expects them to be acknowledged (answers the loading
    // spinner shown in the client), even when there is nothing else to do.
    if ($update->has('callback_query')) {
      $this->answerCallbackQuery($telegram, $update);

      return;
    }

    $message = $update->getMessage();

    if ($message->isEmpty()) {
      return;
    }

    $chatId = (int) data_get($message->get('chat'), 'id');
    $senderId = (int) data_get($message->get('from'), 'id');
    $text = $message->get('text');

    // A running conversation gets the first look at each message: it consumes
    // plain text and /cancel, and leaves every other command to the bus below.
    if (is_string($text) && $this->addUser->isActive($chatId)) {
      if ($this->addUser->handle($telegram, $chatId, $senderId, $text)) {
        return;
      }
    }

    // Slash commands are resolved by the SDK command bus, which maps them to
    // the classes registered in config/telegram.php.
    if ($this->isBotCommand($message)) {
      $telegram->processCommand($update);

      return;
    }

    $this->replyToText($telegram, $message);
  }

  /**
   * Acknowledge a callback query so the client stops its loading indicator.
   */
  private function answerCallbackQuery(Api $telegram, Update $update): void
  {
    $callbackId = $update->callbackQuery->get('id');

    if ($callbackId === null) {
      return;
    }

    $telegram->answerCallbackQuery([
      'callback_query_id' => $callbackId,
    ]);
  }

  /**
   * Echo plain text messages so the bot is visibly working out of the box.
   */
  private function replyToText(Api $telegram, Collection $message): void
  {
    $text = $message->get('text');
    $chatId = data_get($message->get('chat'), 'id');

    if (! is_string($text) || trim($text) === '' || $chatId === null) {
      return;
    }

    $payload = [
      'chat_id' => $chatId,
      'text' => "You said: {$text}, This is unknown command!\n\nPlease use the available commands!\nYou can show them with the /help command",

    ];

    if ($message->get('message_id') !== null) {
      $payload['reply_to_message_id'] = $message->get('message_id');
    }

    $telegram->sendMessage($payload);
  }

  /**
   * Determine whether the message contains a Telegram bot command entity.
   */
  private function isBotCommand(Collection $message): bool
  {
    return collect($message->get('entities', []))
      ->contains(fn($entity): bool => data_get($entity, 'type') === 'bot_command');
  }
}
