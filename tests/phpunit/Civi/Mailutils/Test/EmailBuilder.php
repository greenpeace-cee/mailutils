<?php

namespace Civi\Mailutils\Test;

/**
 * Builds raw RFC 5322 messages for inbound mail tests.
 *
 * Deliberately independent of ezcMail so tests exercise the real parser.
 */
class EmailBuilder {

  private array $headers;

  private ?string $text = 'Message body';

  private ?string $html = NULL;

  private array $attachments = [];

  private string $messageId;

  public function __construct() {
    $this->messageId = bin2hex(random_bytes(8)) . '@mailutils.test';
    $this->headers = [
      'From' => 'sender@example.org',
      'To' => 'inbox@example.com',
      'Subject' => 'Test message',
      'Message-ID' => '<' . $this->messageId . '>',
      'Date' => 'Wed, 19 Dec 2018 10:01:07 +0100',
      'MIME-Version' => '1.0',
    ];
  }

  public static function create(): self {
    return new self();
  }

  public function getMessageId(): string {
    return $this->messageId;
  }

  public function from(string $address): self {
    return $this->header('From', $address);
  }

  public function to(string ...$addresses): self {
    return $this->header('To', implode(', ', $addresses));
  }

  public function cc(string ...$addresses): self {
    return $this->header('Cc', implode(', ', $addresses));
  }

  public function bcc(string ...$addresses): self {
    return $this->header('Bcc', implode(', ', $addresses));
  }

  /**
   * Set the subject, MIME-encoding it if it contains non-ASCII characters
   */
  public function subject(string $subject): self {
    if (preg_match('/[^\x20-\x7e]/', $subject)) {
      $subject = mb_encode_mimeheader($subject, 'UTF-8', 'Q');
    }
    return $this->header('Subject', $subject);
  }

  /**
   * Set the Message-ID (without angle brackets)
   */
  public function messageId(string $messageId): self {
    $this->messageId = $messageId;
    return $this->header('Message-ID', '<' . $messageId . '>');
  }

  /**
   * Set In-Reply-To (without angle brackets)
   */
  public function inReplyTo(?string $messageId): self {
    return $this->header('In-Reply-To', is_null($messageId) ? NULL : '<' . $messageId . '>');
  }

  public function date(?string $date): self {
    return $this->header('Date', $date);
  }

  /**
   * Set a header, or remove it if $value is NULL
   */
  public function header(string $name, ?string $value): self {
    if (is_null($value)) {
      unset($this->headers[$name]);
    }
    else {
      $this->headers[$name] = $value;
    }
    return $this;
  }

  public function text(?string $text): self {
    $this->text = $text;
    return $this;
  }

  public function html(?string $html): self {
    $this->html = $html;
    return $this;
  }

  public function attach(string $filename, string $content, string $mimeType = 'application/octet-stream'): self {
    $this->attachments[] = [
      'filename' => $filename,
      'content' => $content,
      'mime_type' => $mimeType,
    ];
    return $this;
  }

  public function build(): string {
    $part = $this->buildBody();
    $lines = [];
    foreach (array_merge($this->headers, $part['headers']) as $name => $value) {
      $lines[] = "{$name}: {$value}";
    }
    return implode("\r\n", $lines) . "\r\n\r\n" . $part['body'];
  }

  public function __toString(): string {
    return $this->build();
  }

  /**
   * @return array the top-level MIME part: ['headers' => [...], 'body' => '...']
   */
  private function buildBody(): array {
    $parts = [];
    if (!is_null($this->text)) {
      $parts[] = [
        'headers' => [
          'Content-Type' => 'text/plain; charset=utf-8',
          'Content-Transfer-Encoding' => '8bit',
        ],
        'body' => $this->text,
      ];
    }
    if (!is_null($this->html)) {
      $parts[] = [
        'headers' => [
          'Content-Type' => 'text/html; charset=utf-8',
          'Content-Transfer-Encoding' => '8bit',
        ],
        'body' => $this->html,
      ];
    }
    if (count($parts) > 1) {
      $parts = [$this->multipart('alternative', $parts)];
    }
    if (!empty($this->attachments)) {
      foreach ($this->attachments as $attachment) {
        $parts[] = [
          'headers' => [
            'Content-Type' => "{$attachment['mime_type']}; name=\"{$attachment['filename']}\"",
            'Content-Transfer-Encoding' => 'base64',
            'Content-Disposition' => "attachment; filename=\"{$attachment['filename']}\"",
          ],
          'body' => chunk_split(base64_encode($attachment['content'])),
        ];
      }
      $parts = [$this->multipart('mixed', $parts)];
    }
    return $parts[0];
  }

  private function multipart(string $subtype, array $parts): array {
    $boundary = 'mailutils-' . bin2hex(random_bytes(8));
    $body = '';
    foreach ($parts as $part) {
      $body .= "--{$boundary}\r\n";
      foreach ($part['headers'] as $name => $value) {
        $body .= "{$name}: {$value}\r\n";
      }
      $body .= "\r\n" . $part['body'] . "\r\n";
    }
    $body .= "--{$boundary}--\r\n";
    return [
      'headers' => ['Content-Type' => "multipart/{$subtype}; boundary=\"{$boundary}\""],
      'body' => $body,
    ];
  }

}
