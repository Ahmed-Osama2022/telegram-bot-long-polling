<?php

namespace App\Telegram\Conversations;

use Illuminate\Support\Facades\Cache;

/**
 * Stores temporary conversation state, one entry per chat.
 *
 * Telegram is stateless: every update arrives as its own request, so a
 * multi-step flow must remember where the user stopped. Keeping that state in
 * the cache (with a TTL) lets abandoned conversations expire on their own.
 */
class ConversationStore
{
  /**
   * Read the conversation state of the given chat.
   *
   * @return array<string, mixed>|null
   */
  public function get(int $chatId): ?array
  {
    $state = Cache::get($this->key($chatId));

    return is_array($state) ? $state : null;
  }

  /**
   * Persist the conversation state of the given chat.
   *
   * @param  array<string, mixed>  $state
   */
  public function put(int $chatId, array $state): void
  {
    Cache::put($this->key($chatId), $state, $this->ttl());
  }

  /**
   * Forget the conversation state of the given chat.
   */
  public function forget(int $chatId): void
  {
    Cache::forget($this->key($chatId));
  }

  /**
   * Resolve the cache key for a chat.
   */
  private function key(int $chatId): string
  {
    $prefix = (string) config('telegram.conversations.cache_key_prefix', 'telegram:conversation:');

    return $prefix.$chatId;
  }

  /**
   * How long an idle conversation stays alive, in seconds.
   */
  private function ttl(): int
  {
    return max(60, (int) config('telegram.conversations.ttl', 900));
  }
}
