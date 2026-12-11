<?php

namespace Tests\Unit;

use App\Telegram\LongPolling;
use App\Telegram\OffsetStore;
use App\Telegram\UpdateHandler;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;
use Throwable;

/**
 * Unit tests for the long-polling loop.
 *
 * The loop is isolated from console output and logging through callbacks, so it
 * can be exercised here with a mocked Telegram API.
 */
class LongPollingTest extends TestCase
{
  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  public function test_it_returns_after_one_empty_poll_when_running_once(): void
  {
    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('getUpdates')->once()->andReturn([]);

    $handler = Mockery::mock(UpdateHandler::class);
    $handler->shouldReceive('handle')->never();

    $offsets = Mockery::mock(OffsetStore::class);
    $offsets->shouldReceive('get')->once()->andReturn(0);
    $offsets->shouldReceive('put')->never();

    $success = $this->poller($handler, $offsets)->run($telegram, 30, 1, true);

    $this->assertTrue($success);
  }

  public function test_it_handles_updates_and_advances_the_offset(): void
  {
    $update = new Update(['update_id' => 5]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('getUpdates')
      ->once()
      ->with(Mockery::on(fn (array $params): bool => $params['offset'] === 0
        && $params['limit'] === 100
        && $params['timeout'] === 30
        && $params['allowed_updates'] === ['message']))
      ->andReturn([$update]);

    $handler = Mockery::mock(UpdateHandler::class);
    $handler->shouldReceive('handle')->once()->with($telegram, $update);

    $offsets = Mockery::mock(OffsetStore::class);
    $offsets->shouldReceive('get')->once()->andReturn(0);
    $offsets->shouldReceive('put')->once()->with(6);

    $success = $this->poller($handler, $offsets)->run($telegram, 30, 1, true);

    $this->assertTrue($success);
  }

  public function test_it_advances_the_offset_when_handling_an_update_fails(): void
  {
    $update = new Update(['update_id' => 5]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('getUpdates')->once()->andReturn([$update]);

    $handler = Mockery::mock(UpdateHandler::class);
    $handler->shouldReceive('handle')->once()->andThrow(new RuntimeException('boom'));

    $offsets = Mockery::mock(OffsetStore::class);
    $offsets->shouldReceive('get')->once()->andReturn(0);
    $offsets->shouldReceive('put')->once()->with(6);

    $errors = [];
    $onError = function (Throwable $e, string $context, ?Update $failed) use (&$errors): void {
      $errors[] = [
        'message' => $e->getMessage(),
        'context' => $context,
        'update_id' => $failed?->updateId,
      ];
    };

    $success = $this->poller($handler, $offsets)->run($telegram, 30, 1, true, ['message'], null, $onError);

    $this->assertTrue($success);
    $this->assertSame([
      ['message' => 'boom', 'context' => 'update', 'update_id' => 5],
    ], $errors);
  }

  public function test_it_reports_a_failed_request_when_running_once(): void
  {
    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('getUpdates')->once()->andThrow(new RuntimeException('network'));

    $handler = Mockery::mock(UpdateHandler::class);
    $handler->shouldReceive('handle')->never();

    $offsets = Mockery::mock(OffsetStore::class);
    $offsets->shouldReceive('get')->once()->andReturn(0);

    $contexts = [];
    $onError = function (Throwable $e, string $context) use (&$contexts): void {
      $contexts[] = $context.':'.$e->getMessage();
    };

    $success = $this->poller($handler, $offsets)->run($telegram, 30, 1, true, ['message'], null, $onError);

    $this->assertFalse($success);
    $this->assertSame(['polling:network'], $contexts);
  }

  private function poller(UpdateHandler $handler, OffsetStore $offsets): LongPolling
  {
    return new LongPolling($handler, $offsets);
  }
}
