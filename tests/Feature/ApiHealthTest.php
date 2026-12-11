<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Covers the small HTTP API surface that monitors the long-polling bot.
 */
class ApiHealthTest extends TestCase
{
  public function test_health_endpoint_returns_ok(): void
  {
    $this->getJson('/api/health')
      ->assertOk()
      ->assertJsonPath('status', 'ok');
  }

  public function test_telegram_status_endpoint_reports_configuration(): void
  {
    $this->getJson('/api/telegram/status')
      ->assertOk()
      ->assertJsonStructure([
        'configured',
        'bot',
        'offset',
        'timeout',
        'allowed_updates',
      ]);
  }
}
