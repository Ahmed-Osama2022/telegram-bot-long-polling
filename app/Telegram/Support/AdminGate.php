<?php

namespace App\Telegram\Support;

use Telegram\Bot\Objects\Update;

/**
 * Decides whether the sender of an update may run administrative commands.
 *
 * The allow-list lives in config/telegram.php (`admin_ids`, fed by
 * TELEGRAM_ADMIN_IDS). An empty list disables the check, which is convenient
 * during local development but must not be used in production.
 */
class AdminGate
{
  /**
   * Determine whether the update's sender is allowed to run admin commands.
   */
  public function allows(Update $update): bool
  {
    $admins = config('telegram.admin_ids', []);

    if (! is_array($admins) || $admins === []) {
      return true;
    }

    $senderId = (int) data_get($update->all(), 'message.from.id', 0);

    return in_array($senderId, array_map('intval', $admins), true);
  }
}
