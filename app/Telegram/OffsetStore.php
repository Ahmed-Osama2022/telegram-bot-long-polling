<?php

namespace App\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * Persists the offset used by the long-polling loop.
 *
 * Telegram considers an update confirmed as soon as `getUpdates` is called with
 * an offset greater than its id, so the value must survive process restarts.
 * Keeping it in the cache also lets the status endpoint report progress without
 * touching the polling loop.
 */
class OffsetStore
{
  /**
   * Read the next update offset (0 means "start from the beginning").
   */
  public function get(): int
  {
    return (int) Cache::get($this->cacheKey(), 0);
  }

  /**
   * Remember the next update offset.
   */
  public function put(int $offset): void
  {
    Cache::forever($this->cacheKey(), $offset);
  }

  /**
   * Resolve the configured cache key.
   */
  private function cacheKey(): string
  {
    return (string) config('telegram.polling.offset_cache_key', 'telegram:poll:offset');
  }
}
