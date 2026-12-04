<?php

namespace Civi\Mailutils\Test;

use Psr\Log\AbstractLogger;

/**
 * Captures messages sent to Civi::log() while active
 */
class LogCapture extends AbstractLogger {

  public array $records = [];

  private array $originalChannels = [];

  public static function start(): self {
    $capture = new self();
    $manager = \Civi::container()->get('psr_log_manager');
    $capture->originalChannels = \Closure::bind(fn() => $this->channels, $manager, get_class($manager))();
    \Closure::bind(function ($logger) {
      $this->channels = ['default' => $logger];
    }, $manager, get_class($manager))($capture);
    return $capture;
  }

  public function stop(): void {
    $manager = \Civi::container()->get('psr_log_manager');
    $original = $this->originalChannels;
    \Closure::bind(function () use ($original) {
      $this->channels = $original;
    }, $manager, get_class($manager))();
  }

  public function log($level, $message, array $context = []): void {
    $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
  }

  /**
   * Messages logged with the given level
   */
  public function getMessages(string $level): array {
    return array_column(array_filter($this->records, fn($r) => $r['level'] === $level), 'message');
  }

}
