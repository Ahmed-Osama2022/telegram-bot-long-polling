<?php

namespace App\Telegram\Conversations;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Telegram\Bot\Api;
use Throwable;

/**
 * Multi-step flow behind the /adduser command.
 *
 * The bot asks for one field at a time, validates every answer with the same
 * rules the default Laravel registration would use, and only creates the user
 * once the whole payload is valid. Errors are reported immediately and the
 * question is repeated, so a single typo never loses the entered data.
 *
 * The password itself is never stored in the cache: only its hash is kept, and
 * the confirmation step is checked against that hash with `Hash::check()`.
 */
class AddUserConversation
{
  /**
   * Fields in the order the bot asks for them.
   */
  private const FIELDS = ['name', 'email', 'phone', 'password', 'password_confirmation'];

  public function __construct(private ConversationStore $store)
  {
  }

  /**
   * Whether a conversation is currently running in this chat.
   */
  public function isActive(int $chatId): bool
  {
    return $this->store->get($chatId) !== null;
  }

  /**
   * Start the flow and ask for the first field.
   */
  public function start(Api $telegram, int $chatId, int $userId): void
  {
    $this->store->put($chatId, [
      'started_by' => $userId,
      'field' => 'name',
      'data' => [],
    ]);

    $this->send($telegram, $chatId, "🆕 <b>Add user</b>\n\n"
      ."Send /cancel at any time to abort.\n\n"
      .$this->prompt('name'));
  }

  /**
   * Consume one message of the flow.
   *
   * @return bool True when the message belonged to the conversation, false when
   *              it should be handled by the command bus instead.
   */
  public function handle(Api $telegram, int $chatId, int $userId, string $text): bool
  {
    $state = $this->store->get($chatId);

    if ($state === null) {
      return false;
    }

    $text = trim($text);
    $field = (string) $state['field'];

    // /cancel always aborts; any other command is left to the command bus so
    // /start, /help, ... keep working in the middle of the flow.
    if (Str::startsWith($text, '/')) {
      if (Str::startsWith($text, '/cancel')) {
        $this->cancel($telegram, $chatId);

        return true;
      }

      if (! Str::startsWith($text, '/skip')) {
        return false;
      }
    }

    if ((int) $state['started_by'] !== $userId) {
      $this->send($telegram, $chatId, '⚠️ Only the person who started this request can finish it. Send /cancel to abort.');

      return true;
    }

    if ($text === '/skip' && $field !== 'phone') {
      $this->send($telegram, $chatId, "⚠️ Only the phone number can be skipped.\n\n".$this->prompt($field));

      return true;
    }

    $value = $text === '/skip' ? null : $text;
    $errors = $this->validateField($field, $value, $state['data']);

    if ($errors !== []) {
      $this->send($telegram, $chatId, "⚠️ <b>Validation failed</b>\n\n"
        .$this->formatErrors($errors)."\n\n"
        .$this->prompt($field));

      return true;
    }

    $this->advance($telegram, $chatId, $state, $field, $value);

    return true;
  }

  /**
   * Abort the flow and forget everything the user typed.
   */
  public function cancel(Api $telegram, int $chatId): void
  {
    $this->store->forget($chatId);

    $this->send($telegram, $chatId, '❌ Add user cancelled.');
  }

  /**
   * Validate a single answer using the default Laravel registration rules.
   *
   * @param  array<string, mixed>  $data  Answers collected so far.
   * @return list<string> Validation messages (empty when the value is valid).
   */
  private function validateField(string $field, ?string $value, array $data): array
  {
    $rules = match ($field) {
      'name' => [
        'value' => ['required', 'string', 'max:255'],
      ],
      'email' => [
        'value' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
      ],
      'phone' => [
        'value' => ['nullable', 'string', 'max:20'],
      ],
      'password' => [
        'value' => ['required', 'string', Password::defaults()],
      ],
      'password_confirmation' => [], // Compared against the stored hash below.
      default => [],
    };

    if ($field === 'password_confirmation') {
      return $this->confirmationErrors((string) $value, $data);
    }

    $validator = Validator::make(['value' => $value], $rules, [
      'value.required' => 'The '.$this->label($field).' field is required.',
      'value.string' => 'The '.$this->label($field).' must be a string.',
      'value.max' => 'The '.$this->label($field).' may not be greater than :max characters.',
      'value.lowercase' => 'The '.$this->label($field).' must be lowercase.',
      'value.email' => 'The '.$this->label($field).' must be a valid email address.',
      'value.unique' => 'That '.$this->label($field).' is already taken.',
    ]);

    return $validator->errors()->all();
  }

  /**
   * Check the password confirmation against the hash stored earlier.
   *
   * @param  array<string, mixed>  $data
   * @return list<string>
   */
  private function confirmationErrors(string $confirmation, array $data): array
  {
    $hash = (string) ($data['password_hash'] ?? '');

    if ($hash !== '' && Hash::check($confirmation, $hash)) {
      return [];
    }

    return ['The password confirmation does not match.'];
  }

  /**
   * Store the answer and either ask the next question or create the user.
   *
   * @param  array<string, mixed>  $state
   */
  private function advance(Api $telegram, int $chatId, array $state, string $field, ?string $value): void
  {
    $data = $state['data'];

    // Keep only a hash so the plain password never sits in the cache.
    if ($field === 'password') {
      $data['password_hash'] = Hash::make((string) $value);

      $this->store->put($chatId, [
        'started_by' => $state['started_by'],
        'field' => 'password_confirmation',
        'data' => $data,
      ]);
      $this->send($telegram, $chatId, $this->prompt('password_confirmation'));

      return;
    }

    // The confirmation value equals the password (already verified above), so
    // it is the one persisted on the model.
    if ($field === 'password_confirmation') {
      $this->create($telegram, $chatId, $data, (string) $value);

      return;
    }

    $data[$field] = $value;

    $next = $this->nextField($field);

    if ($next === null) {
      $this->create($telegram, $chatId, $data, '');

      return;
    }

    $this->store->put($chatId, [
      'started_by' => $state['started_by'],
      'field' => $next,
      'data' => $data,
    ]);
    $this->send($telegram, $chatId, $this->prompt($next));
  }

  /**
   * Create the user and end the conversation.
   *
   * @param  array<string, mixed>  $data
   */
  private function create(Api $telegram, int $chatId, array $data, string $password): void
  {
    $this->store->forget($chatId);

    try {
      $user = User::create([
        'name' => $data['name'] ?? '',
        'email' => $data['email'] ?? '',
        'phone' => $data['phone'] ?? null,
        'password' => $password,
      ]);
    } catch (Throwable $e) {
      report($e);

      $this->send($telegram, $chatId, '❌ Could not create the user: '.e($e->getMessage()));

      return;
    }

    $this->send($telegram, $chatId, "✅ <b>User created</b>\n\n"
      .sprintf(
        '#%d %s — %s · %s',
        $user->id,
        e($user->name),
        e($user->email),
        filled($user->phone) ? e($user->phone) : '<i>no phone</i>',
      ));
  }

  /**
   * Next field after the given one, if any.
   */
  private function nextField(string $field): ?string
  {
    $index = array_search($field, self::FIELDS, true);

    return self::FIELDS[$index + 1] ?? null;
  }

  /**
   * Human readable field name used in validation messages.
   */
  private function label(string $field): string
  {
    return Str::headline($field);
  }

  /**
   * The question sent to the user for a given field.
   */
  private function prompt(string $field): string
  {
    return match ($field) {
      'name' => '👤 Send the user <b>name</b>.',
      'email' => '📧 Send the <b>email</b> address.',
      'phone' => '📱 Send the <b>phone number</b>, or /skip to leave it empty.',
      'password' => '🔒 Send a <b>password</b> (at least 8 characters).',
      'password_confirmation' => '🔒 Send the <b>password</b> again to confirm.',
      default => '',
    };
  }

  /**
   * Render a list of validation messages as an HTML bullet list.
   *
   * @param  list<string>  $errors
   */
  private function formatErrors(array $errors): string
  {
    return implode("\n", array_map(
      static fn (string $error): string => '• '.e($error),
      $errors,
    ));
  }

  /**
   * Send a plain HTML message to the chat.
   */
  private function send(Api $telegram, int $chatId, string $text): void
  {
    $telegram->sendMessage([
      'chat_id' => $chatId,
      'text' => $text,
      'parse_mode' => 'HTML',
    ]);
  }
}
