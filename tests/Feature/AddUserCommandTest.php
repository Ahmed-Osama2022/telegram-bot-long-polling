<?php

namespace Tests\Feature;

use App\Models\User;
use App\Telegram\Commands\AddUserCommand;
use App\Telegram\Conversations\AddUserConversation;
use App\Telegram\Conversations\ConversationStore;
use App\Telegram\Support\AdminGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Message;
use Telegram\Bot\Objects\Update;

/**
 * Feature tests for the guided /adduser flow.
 *
 * The Telegram API is mocked, the cache is the array store configured in
 * phpunit.xml, and `RefreshDatabase` keeps everything inside the in-memory
 * SQLite database.
 */
class AddUserCommandTest extends TestCase
{
  use RefreshDatabase;

  /** @var list<array<string, mixed>> */
  private array $sent = [];

  private Api $telegram;

  protected function setUp(): void
  {
    parent::setUp();

    $this->sent = [];

    $reply = Mockery::mock(Message::class);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('sendMessage')
      ->zeroOrMoreTimes()
      ->andReturnUsing(function (array $payload) use ($reply): Message {
        $this->sent[] = $payload;

        return $reply;
      });

    $this->telegram = $telegram;
  }

  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  public function test_the_full_flow_creates_the_user(): void
  {
    $this->start();

    $this->answer('Sara Ahmed');
    $this->answer('Sara@Example.com'); // uppercase: must fail the lowercase rule
    $this->answer('sara@example.com');
    $this->answer('/skip');
    $this->answer('secret-pass');
    $this->answer('secret-pass');

    $user = User::where('email', 'sara@example.com')->first();

    $this->assertNotNull($user);
    $this->assertSame('Sara Ahmed', $user->name);
    $this->assertNull($user->phone);
    $this->assertTrue(password_verify('secret-pass', $user->password));
    $this->assertStringContainsString('User created', $this->last());
    $this->assertFalse($this->conversation()->isActive(100));
  }

  public function test_it_reports_validation_errors_and_asks_again(): void
  {
    $this->start();

    $this->answer('');
    $this->assertStringContainsString('Validation failed', $this->last());
    $this->assertStringContainsString('The Name field is required.', $this->last());

    $this->answer('Sara');
    $this->answer('not-an-email');
    $this->assertStringContainsString('valid email address', $this->last());

    // Valid email advances to the (optional) phone step.
    $this->answer('taken@example.com');
    $this->assertStringContainsString('phone', $this->last());
  }

  public function test_it_rejects_an_email_that_is_already_taken(): void
  {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->start();
    $this->answer('Sara');
    $this->answer('taken@example.com');

    $this->assertStringContainsString('already taken', $this->last());
  }

  public function test_it_rejects_a_short_password_and_a_mismatch(): void
  {
    $this->start();
    $this->answer('Sara');
    $this->answer('sara@example.com');
    $this->answer('/skip');

    $this->answer('short');
    $this->assertStringContainsString('Validation failed', $this->last());

    $this->answer('long-enough');
    $this->answer('different-one');
    $this->assertStringContainsString('password confirmation does not match', $this->last());

    $this->assertDatabaseCount('users', 0);
  }

  public function test_it_can_be_cancelled(): void
  {
    $this->start();
    $this->answer('Sara');
    $this->answer('/cancel');

    $this->assertStringContainsString('cancelled', $this->last());
    $this->assertFalse($this->conversation()->isActive(100));
    $this->assertDatabaseCount('users', 0);
  }

  public function test_only_the_starter_can_finish_the_flow(): void
  {
    $this->start(senderId: 42);

    $this->answer('Sara', senderId: 7);

    $this->assertStringContainsString('Only the person who started', $this->last());
    $this->assertTrue($this->conversation()->isActive(100));
  }

  public function test_other_commands_are_left_to_the_command_bus(): void
  {
    $this->start();

    // `handle()` returns false so UpdateHandler falls through to the command bus.
    $consumed = $this->conversation()->handle($this->telegram, 100, 42, '/start');

    $this->assertFalse($consumed);
    $this->assertTrue($this->conversation()->isActive(100));
  }

  public function test_a_second_adduser_while_active_is_refused(): void
  {
    $this->start();
    $this->start();

    $this->assertStringContainsString('already in progress', $this->last());
  }

  public function test_non_admins_cannot_start_the_flow(): void
  {
    config()->set('telegram.admin_ids', [42]);

    $this->start(senderId: 7);

    $this->assertStringContainsString('not allowed', $this->last());
    $this->assertFalse($this->conversation()->isActive(100));
  }

  /**
   * Send /adduser as the given sender.
   */
  private function start(int $senderId = 42): void
  {
    (new AddUserCommand($this->conversation(), new AdminGate()))->make(
      $this->telegram,
      $this->update('/adduser', $senderId),
      [],
    );
  }

  /**
   * Feed one message to the running conversation.
   */
  private function answer(string $text, int $senderId = 42): void
  {
    $this->conversation()->handle($this->telegram, 100, $senderId, $text);
  }

  /**
   * Resolve the conversation wired to the real cache store.
   */
  private function conversation(): AddUserConversation
  {
    return $this->app->make(AddUserConversation::class);
  }

  /**
   * Build an update shaped like a Telegram message from a private chat.
   */
  private function update(string $text, int $senderId = 42): Update
  {
    return new Update([
      'update_id' => 1,
      'message' => [
        'message_id' => 2,
        'text' => $text,
        'chat' => ['id' => 100, 'type' => 'private'],
        'from' => [
          'id' => $senderId,
          'is_bot' => false,
          'first_name' => 'Admin',
        ],
        'entities' => [
          ['type' => 'bot_command', 'offset' => 0, 'length' => strlen($text)],
        ],
      ],
    ]);
  }

  /**
   * Text of the last message sent to Telegram.
   */
  private function last(): string
  {
    $payload = $this->sent[count($this->sent) - 1] ?? [];

    return (string) ($payload['text'] ?? '');
  }
}
