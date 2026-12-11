<?php

namespace App\Telegram\Commands;

use App\Models\User;
use App\Telegram\Support\AdminGate;
use Illuminate\Support\Str;
use Telegram\Bot\Commands\Command;

/**
 * Handles the /users command.
 *
 * Lists the application users (`users` table) newest first — the same order the
 * admin would see in a "latest registrations" widget. Output is escaped and
 * truncated because Telegram rejects messages longer than 4096 characters.
 */
class UsersCommand extends Command
{
  /**
   * @var string Command name used by Telegram (without the leading slash).
   */
  protected string $name = 'users';

  /**
   * @var string Description shown by the built-in /help command.
   */
  protected string $description = 'List registered users (newest first)';

  /**
   * How many users to show before adding a "…and N more" note.
   */
  private const PAGE_SIZE = 50;

  /**
   * Maximum characters sent to Telegram (the API limit is 4096).
   */
  private const MAX_LENGTH = 3800;

  public function __construct(private AdminGate $gate)
  {
  }

  /**
   * Reply with the most recently registered users.
   */
  public function handle(): void
  {
    if (! $this->gate->allows($this->update)) {
      $this->replyWithMessage([
        'text' => AdminGate::DENIED_MESSAGE,
        'parse_mode' => 'HTML',
      ]);

      return;
    }

    $total = User::count();

    if ($total === 0) {
      $this->replyWithMessage(['text' => 'No users found.']);

      return;
    }

    $users = User::query()
      ->orderByDesc('id')
      ->limit(self::PAGE_SIZE)
      ->get(['id', 'name', 'email', 'phone']);

    $lines = $users
      ->map(fn (User $user): string => $this->formatUser($user))
      ->all();

    $text = "👥 <b>Users</b> (newest first)\n"
      .sprintf("Showing %d of %d.\n\n", $users->count(), $total)
      .implode("\n", $lines);

    if ($total > $users->count()) {
      $text .= "\n\n…and ".($total - $users->count()).' more.';
    }

    $this->replyWithMessage([
      'text' => Str::limit($text, self::MAX_LENGTH, "\n…"),
      'parse_mode' => 'HTML',
    ]);
  }

  /**
   * Render one user as an HTML line, escaping every user-provided value.
   */
  private function formatUser(User $user): string
  {
    $phone = filled($user->phone)
      ? e($user->phone)
      : '<i>no phone</i>';

    return sprintf(
      '#%d <b>%s</b> — %s · %s',
      $user->id,
      e($user->name),
      e($user->email),
      $phone,
    );
  }
}
