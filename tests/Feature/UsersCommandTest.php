<?php

namespace Tests\Feature;

use App\Models\User;
use App\Telegram\Commands\UsersCommand;
use App\Telegram\Support\AdminGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;
use Telegram\Bot\Api;
use Telegram\Bot\Objects\Update;

/**
 * Feature tests for the /users bot command.
 *
 * Uses `RefreshDatabase` against the in-memory SQLite database configured in
 * phpunit.xml, so the real development database is never touched.
 */
class UsersCommandTest extends TestCase
{
  use RefreshDatabase;

  protected function tearDown(): void
  {
    Mockery::close();

    parent::tearDown();
  }

  public function test_it_lists_users_newest_first(): void
  {
    User::factory()->create(['name' => 'Oldest', 'email' => 'oldest@example.com', 'phone' => '01000000000']);
    User::factory()->create(['name' => 'Newest', 'email' => 'newest@example.com', 'phone' => null]);

    $payload = $this->runCommand();

    $this->assertSame(999, $payload['chat_id']);
    $this->assertSame('HTML', $payload['parse_mode']);
    $this->assertStringContainsString('Showing 2 of 2', $payload['text']);
    $this->assertStringContainsString('01000000000', $payload['text']);
    $this->assertStringContainsString('no phone', $payload['text']);
    $this->assertStringContainsString('Newest', $payload['text']);

    // Newest user must appear before the oldest one.
    $this->assertLessThan(
      strpos($payload['text'], 'Oldest'),
      strpos($payload['text'], 'Newest'),
    );
  }

  public function test_it_escapes_user_input(): void
  {
    User::factory()->create([
      'name' => '<b>Hacker</b>',
      'email' => 'hacker@example.com',
      'phone' => null,
    ]);

    $payload = $this->runCommand();

    $this->assertStringContainsString('&lt;b&gt;Hacker&lt;/b&gt;', $payload['text']);
    $this->assertStringNotContainsString('<b>Hacker</b>', $payload['text']);
  }

  public function test_it_reports_when_there_are_no_users(): void
  {
    $payload = $this->runCommand();

    $this->assertSame('No users found.', $payload['text']);
  }

  public function test_it_blocks_senders_outside_the_admin_list(): void
  {
    config()->set('telegram.admin_ids', [42]);
    User::factory()->create();

    $payload = $this->runCommand(senderId: 7);

    $this->assertSame('⛔ You are not allowed to run this command.', $payload['text']);
  }

  public function test_it_allows_senders_inside_the_admin_list(): void
  {
    config()->set('telegram.admin_ids', [42]);
    User::factory()->create(['name' => 'Admin Visible']);

    $payload = $this->runCommand(senderId: 42);

    $this->assertStringContainsString('Admin Visible', $payload['text']);
  }

  /**
   * Run the command against a mocked Telegram API and return the sent payload.
   *
   * @return array<string, mixed>
   */
  private function runCommand(int $senderId = 7): array
  {
    $update = new Update([
      'update_id' => 1,
      'message' => [
        'message_id' => 2,
        'text' => '/users',
        'chat' => ['id' => 999, 'type' => 'private'],
        'from' => [
          'id' => $senderId,
          'is_bot' => false,
          'first_name' => 'Tester',
        ],
      ],
    ]);

    $telegram = Mockery::mock(Api::class);
    $telegram->shouldReceive('sendMessage')
      ->once()
      ->with(Mockery::capture($payload));

    // `make()` wires the update and calls `handle()` itself.
    (new UsersCommand(new AdminGate()))->make($telegram, $update, []);

    return $payload;
  }
}
