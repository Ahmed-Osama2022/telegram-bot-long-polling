<?php

namespace Tests\Unit;

use App\Telegram\Commands\InfoCommand;
use Mockery;
use PHPUnit\Framework\TestCase;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;
use Telegram\Bot\Objects\User;

/**
 * Unit tests for the /info bot command.
 *
 * The command only exists for the SDK when it is registered in
 * config/telegram.php; these tests cover the reply it builds once resolved.
 */
class InfoCommandTest extends TestCase
{
  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  public function test_it_replies_with_the_bot_identity(): void
  {
    $update = new Update([
      'update_id' => 1,
      'message' => [
        'message_id' => 2,
        'text' => '/info',
        'chat' => ['id' => 777, 'type' => 'private'],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('getMe')->once()->andReturn(new User([
      'id' => 42,
      'is_bot' => true,
      'first_name' => 'Demo Bot',
      'username' => 'demo_bot',
    ]));
    $telegram->shouldReceive('sendMessage')
      ->once()
      ->with(Mockery::capture($payload));

    // `make()` wires the update and runs `handle()` — it does not return the command.
    (new InfoCommand())->make($telegram, $update, []);

    $this->assertSame(777, $payload['chat_id']);
    $this->assertSame('HTML', $payload['parse_mode']);
    $this->assertStringContainsString('Demo Bot', $payload['text']);
    $this->assertStringContainsString('@demo_bot', $payload['text']);
    $this->assertStringContainsString('42', $payload['text']);
    $this->assertStringContainsString('/status', $payload['text']);
  }
}
