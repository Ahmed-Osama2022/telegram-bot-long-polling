<?php

namespace Tests\Feature;

use App\Telegram\Commands\InfoCommand;
use App\Telegram\Support\AdminGate;
use Mockery;
use Tests\TestCase;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;
use Telegram\Bot\Objects\User;

/**
 * Feature tests for the /info bot command.
 *
 * It lives in Feature (not Unit) because the command reads `config()`, which
 * needs the booted application container.
 */
class InfoCommandTest extends TestCase
{
  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  public function test_it_replies_with_the_bot_and_sender_identity(): void
  {
    $payload = $this->runCommand(chatId: 777, userId: 555);

    $this->assertSame(777, $payload['chat_id']);
    $this->assertSame('HTML', $payload['parse_mode']);
    $this->assertStringContainsString('Demo Bot', $payload['text']);
    $this->assertStringContainsString('@demo_bot', $payload['text']);
    $this->assertStringContainsString('42', $payload['text']);

    // The sender identity is what an admin needs in order to grant access.
    $this->assertStringContainsString('User ID: <code>555</code>', $payload['text']);
    $this->assertStringContainsString('Chat ID: <code>777</code>', $payload['text']);
    $this->assertStringContainsString('Chat type: private', $payload['text']);

    $this->assertStringContainsString('/adduser', $payload['text']);
  }

  public function test_it_tells_a_denied_sender_to_ask_the_admin(): void
  {
    config()->set('telegram.admin_ids', [42]);

    $payload = $this->runCommand(chatId: 777, userId: 555);

    $this->assertStringContainsString('not granted', $payload['text']);
    $this->assertStringContainsString('TELEGRAM_ADMIN_IDS', $payload['text']);
  }

  public function test_it_confirms_access_for_a_listed_admin(): void
  {
    config()->set('telegram.admin_ids', [42]);

    $payload = $this->runCommand(chatId: 777, userId: 42);

    $this->assertStringContainsString('granted', $payload['text']);
    $this->assertStringNotContainsString('not granted', $payload['text']);
  }

  public function test_it_explains_that_the_allow_list_is_not_configured(): void
  {
    config()->set('telegram.admin_ids', []);

    $payload = $this->runCommand(chatId: 777, userId: 555);

    $this->assertStringContainsString('allow-list not configured', $payload['text']);
  }

  /**
   * Run the command against a mocked Telegram API and return the sent payload.
   *
   * @return array<string, mixed>
   */
  private function runCommand(int $chatId, int $userId): array
  {
    $update = new Update([
      'update_id' => 1,
      'message' => [
        'message_id' => 2,
        'text' => '/info',
        'chat' => ['id' => $chatId, 'type' => 'private'],
        'from' => [
          'id' => $userId,
          'is_bot' => false,
          'first_name' => 'Tester',
        ],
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

    (new InfoCommand(new AdminGate()))->make($telegram, $update, []);

    return $payload;
  }
}
