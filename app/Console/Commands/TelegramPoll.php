<?php

namespace App\Console\Commands;

use App\Telegram\LongPolling;
use App\Telegram\OffsetStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Telegram\Bot\BotsManager;
use Telegram\Bot\Objects\Update;
use Throwable;

/**
 * Artisan entry point for the Telegram long-polling bot.
 *
 * The polling loop itself lives in {@see LongPolling}; this command only
 * resolves options, reports progress on the console and keeps the token guard.
 *
 * Run it with:
 *   php artisan telegram:poll
 */
class TelegramPoll extends Command
{
  /**
   * @var string
   */
  protected $signature = 'telegram:poll
  {--once : Process pending updates once and exit (useful for tests)}
  {--timeout= : Long-polling timeout in seconds (defaults to TELEGRAM_POLL_TIMEOUT)}
  {--sleep=2 : Seconds to wait before retrying after a failed request}';

  /**
   * @var string
   */
  protected $description = 'Run the Telegram bot in long-polling mode (no webhook)';

  /**
   * Execute the console command.
   */
  public function handle(BotsManager $bots, LongPolling $polling, OffsetStore $offsets): int
  {
    if (! filled($this->botToken())) {
      $this->error('TELEGRAM_BOT_TOKEN is not set. Add it to your .env file and run the command again.');

      return self::FAILURE;
    }

    $timeout = $this->option('timeout') !== null
      ? (int) $this->option('timeout')
      : (int) config('telegram.polling.timeout', 30);
    $sleep = max(1, (int) $this->option('sleep'));
    $once = (bool) $this->option('once');
    $allowedUpdates = config('telegram.polling.allowed_updates', ['message']);

    $this->info("Telegram long polling started (timeout: {$timeout}s, offset: {$offsets->get()}).");
    $this->line('Press Ctrl+C to stop.');

    $success = $polling->run(
      $bots->bot(),
      $timeout,
      $sleep,
      $once,
      $allowedUpdates,
      function (int $count): void {
        $this->info("Received {$count} update(s).");
      },
      function (Throwable $e, string $context, ?Update $update = null): void {
        $this->reportFailure($e, $context, $update);
      },
    );

    return $success ? self::SUCCESS : self::FAILURE;
  }

  /**
   * Log a failure and print a short message on the console.
   *
   * @param  'polling'|'update'  $context
   */
  private function reportFailure(Throwable $e, string $context, ?Update $update): void
  {
    if ($context === 'update') {
      Log::error('Telegram update handling failed.', [
        'update_id' => $update?->updateId,
        'exception' => $e,
      ]);
      $this->error("Update {$update?->updateId} failed: {$e->getMessage()}");

      return;
    }

    Log::error('Telegram long polling request failed.', ['exception' => $e]);
    $this->error("Polling failed: {$e->getMessage()}");
  }

  /**
   * Resolve the token of the default bot without instantiating the SDK.
   */
  private function botToken(): ?string
  {
    $bot = (string) config('telegram.default', 'default');

    return config("telegram.bots.{$bot}.token");
  }
}
