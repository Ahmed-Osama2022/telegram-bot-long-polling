<?php

namespace App\Telegram;

use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;
use Throwable;

/**
 * Implements the `getUpdates` long-polling loop.
 *
 * The loop is deliberately free of console output and logging: callers pass
 * callbacks to react to received batches and failures. That keeps it reusable
 * from an Artisan command, a queue worker or a test without changes.
 */
class LongPolling
{
  public function __construct(
    private UpdateHandler $handler,
    private OffsetStore $offsets,
  ) {
  }

  /**
   * Poll Telegram until the process stops (or once, when $once is true).
   *
   * @param  array<int, string>  $allowedUpdates
   * @param  (callable(int): void)|null  $onBatch  Called with the number of updates in a batch.
   * @param  (callable(Throwable, 'polling'|'update', Update|null): void)|null  $onError
   *         Called when fetching a batch fails (`polling`) or when a single
   *         update cannot be handled (`update`).
   * @return bool True when the run finished successfully, false on failure.
   */
  public function run(
    Api $telegram,
    int $timeout,
    int $sleep,
    bool $once,
    array $allowedUpdates = ['message'],
    ?callable $onBatch = null,
    ?callable $onError = null,
  ): bool {
    $offset = $this->offsets->get();

    while (true) {
      try {
        $updates = $telegram->getUpdates([
          'offset' => $offset,
          'limit' => 100,
          'timeout' => $timeout,
          'allowed_updates' => $allowedUpdates,
        ]);
      } catch (Throwable $e) {
        if ($onError !== null) {
          $onError($e, 'polling', null);
        }

        if ($once) {
          return false;
        }

        sleep($sleep);

        continue;
      }

      if ($updates !== [] && $onBatch !== null) {
        $onBatch(count($updates));
      }

      foreach ($updates as $update) {
        $offset = $this->handle($telegram, $update, $onError);
      }

      if ($once) {
        return true;
      }
    }
  }

  /**
   * Handle one update and return the next offset.
   *
   * The offset advances even when handling fails: otherwise a single "poison"
   * update would block the queue forever. The caller decides how to report the
   * failure through the `onError` callback.
   */
  private function handle(Api $telegram, Update $update, ?callable $onError): int
  {
    try {
      $this->handler->handle($telegram, $update);
    } catch (Throwable $e) {
      if ($onError !== null) {
        $onError($e, 'update', $update);
      }
    }

    $nextOffset = ((int) $update->updateId) + 1;
    $this->offsets->put($nextOffset);

    return $nextOffset;
  }
}
