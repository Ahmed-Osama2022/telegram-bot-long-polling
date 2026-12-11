<?php

namespace Tests\Unit;

use App\Telegram\Conversations\AddUserConversation;
use App\Telegram\UpdateHandler;
use Mockery;
use PHPUnit\Framework\TestCase;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;

/**
 * Unit tests for the transport-agnostic update handler.
 */
class UpdateHandlerTest extends TestCase
{
  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  /**
   * Build a handler whose add-user conversation is never active.
   */
  private function handler(): UpdateHandler
  {
    $conversation = Mockery::mock(AddUserConversation::class);
    $conversation->shouldReceive('isActive')->andReturn(false);

    return new UpdateHandler($conversation);
  }

  public function test_it_routes_text_to_an_active_conversation(): void
  {
    $update = new Update([
      'update_id' => 13,
      'message' => [
        'message_id' => 3,
        'text' => 'Sara',
        'chat' => ['id' => 123, 'type' => 'private'],
        'from' => ['id' => 9, 'is_bot' => false, 'first_name' => 'Admin'],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldNotReceive('sendMessage');
    $telegram->shouldNotReceive('processCommand');

    $conversation = Mockery::mock(AddUserConversation::class);
    $conversation->shouldReceive('isActive')->once()->with(123)->andReturn(true);
    $conversation->shouldReceive('handle')
      ->once()
      ->with($telegram, 123, 9, 'Sara')
      ->andReturn(true);

    (new UpdateHandler($conversation))->handle($telegram, $update);

    $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
  }

  public function test_it_echoes_plain_text_messages(): void
  {
    $update = new Update([
      'update_id' => 10,
      'message' => [
        'message_id' => 99,
        'text' => 'hello',
        'chat' => ['id' => 123, 'type' => 'private'],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('sendMessage')
      ->once()
      ->with(Mockery::capture($payload));

    $this->handler()->handle($telegram, $update);

    $this->assertSame(123, $payload['chat_id']);
    $this->assertSame(
      "You said: hello, This is unknown command!\n\n"
        ."Please use the available commands!\n"
        .'You can show them with the /help command',
      $payload['text'],
    );
    $this->assertSame(99, $payload['reply_to_message_id']);
  }

  public function test_it_delegates_commands_to_the_command_bus(): void
  {
    $update = new Update([
      'update_id' => 11,
      'message' => [
        'message_id' => 1,
        'text' => '/start',
        'chat' => ['id' => 5, 'type' => 'private'],
        'entities' => [
          ['type' => 'bot_command', 'offset' => 0, 'length' => 6],
        ],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('processCommand')
      ->once()
      ->with(Mockery::capture($handled));

    $this->handler()->handle($telegram, $update);

    $this->assertSame($update, $handled);
  }

  public function test_it_acknowledges_callback_queries(): void
  {
    $update = new Update([
      'update_id' => 12,
      'callback_query' => [
        'id' => 'callback-1',
        'chat_instance' => 'abc',
        'from' => ['id' => 1, 'is_bot' => false, 'first_name' => 'User'],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('answerCallbackQuery')
      ->once()
      ->with(Mockery::capture($payload));

    $this->handler()->handle($telegram, $update);

    $this->assertSame(['callback_query_id' => 'callback-1'], $payload);
  }
}
