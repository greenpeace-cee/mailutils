<?php

namespace Civi\Mailutils\Api4;

use Civi\Api4\Activity;
use Civi\Api4\MailutilsMessage;
use Civi\Api4\MailutilsMessageParty;
use Civi\Mailutils\Test\Mailbox;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test sending messages via MailutilsMessage.send
 *
 * Covers the integration with ezcMailComposer and
 * CRM_Utils_Mail_Incoming::formatMailPart. Sending is simulated
 * (CIVICRM_MAIL_LOG).
 *
 * @group headless
 */
class SendTest extends MailutilsTestCase {

  private Mailbox $mailbox;

  private array $contactIds;

  public function setUp(): void {
    parent::setUp();
    $this->mailbox = $this->createMailbox();
    $this->contactIds = [
      'agent@example.com' => $this->createContact('agent@example.com'),
      'customer@example.org' => $this->createContact('customer@example.org'),
    ];
  }

  /**
   * Create a draft message the way supportcase does
   *
   * @param array $messageValues
   * @param array|null $parties
   *   [party type, email, name] tuples, NULL for defaults
   * @param string $status
   */
  private function createDraft(array $messageValues = [], ?array $parties = NULL, string $status = 'Draft'): array {
    $activityId = Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Email')
      ->addValue('status_id:name', $status)
      ->addValue('subject', 'Re: Your question')
      ->addValue('details', '<p>Draft details</p>')
      ->addValue('source_contact_id', $this->contactIds['agent@example.com'])
      ->addValue('target_contact_id', [$this->contactIds['customer@example.org']])
      ->execute()
      ->single()['id'];

    $message = MailutilsMessage::create(FALSE)
      ->setValues([
        'activity_id' => $activityId,
        'mail_setting_id' => $this->mailbox->mailSettingId,
        'subject' => 'Re: Your question',
        'message_id' => bin2hex(random_bytes(8)) . '@mailutils.test',
        'in_reply_to' => 'original@mailutils.test',
        'headers' => json_encode(['References' => '<original@mailutils.test>']),
        'body' => json_encode(['html' => '<p>Hello <b>customer</b></p>', 'text' => 'Hello customer']),
      ])
      ->execute()
      ->single();
    if ($messageValues) {
      // update instead of create: create requires body and resolves threads by subject
      MailutilsMessage::update(FALSE)
        ->addWhere('id', '=', $message['id'])
        ->setValues($messageValues)
        ->execute();
    }

    $parties ??= [
      ['from', 'agent@example.com', 'Support Agent'],
      ['to', 'customer@example.org', 'Customer'],
      ['cc', 'customer@example.org', NULL],
      ['bcc', 'agent@example.com', NULL],
    ];
    foreach ($parties as [$type, $email, $name]) {
      MailutilsMessageParty::create(FALSE)
        ->addValue('mailutils_message_id', $message['id'])
        ->addValue('party_type_id:name', $type)
        ->addValue('email', $email)
        ->addValue('name', $name)
        ->addValue('contact_id', $this->contactIds[$email])
        ->execute();
    }
    return $message;
  }

  private function send(int $messageId) {
    return MailutilsMessage::send(FALSE)
      ->setMessageId($messageId)
      ->execute();
  }

  public function testSend(): void {
    $log = $this->captureLog();
    $draft = $this->createDraft();
    civicrm_api3('Attachment', 'create', [
      'entity_table' => 'civicrm_activity',
      'entity_id' => $draft['activity_id'],
      'name' => 'invoice.txt',
      'mime_type' => 'text/plain',
      'content' => 'Attachment content',
    ]);

    $result = $this->send($draft['id']);
    $this->assertEquals([['message_status' => 'sent']], (array) $result);
    $simulation = array_values(array_filter($log->records, fn($r) => $r['message'] === "Simulating sending of MailutilsMessage ID={$draft['id']}"));
    $this->assertCount(1, $simulation);
    $this->assertEquals(
      [['name' => 'invoice.txt', 'mime_type' => 'text/plain']],
      $simulation[0]['context']['attachments'],
      'Attachments should be sent with their original name'
    );

    $message = $this->getMessage($draft['message_id']);
    $this->assertEquals('Completed', $message['activity_id.status_id:name']);
    $this->assertStringContainsString('Hello', $message['activity_id.details']);

    // the headers that were sent
    $headers = json_decode($message['headers'], TRUE);
    $this->assertEquals('<' . $draft['message_id'] . '>', $headers['Message-Id']);
    $this->assertEquals('<original@mailutils.test>', $headers['In-Reply-To']);
    $this->assertEquals('<original@mailutils.test>', $headers['References']);
    $this->assertStringContainsString('Support Agent', iconv_mime_decode($headers['From'], 0, 'UTF-8'));
    $this->assertStringContainsString('<agent@example.com>', $headers['From']);
    $this->assertStringContainsString('customer@example.org', $headers['To']);
    $this->assertStringContainsString('customer@example.org', $headers['Cc']);
    $this->assertArrayNotHasKey('Bcc', $headers);
    $this->assertEquals('Re: Your question', iconv_mime_decode($headers['Subject'], 0, 'UTF-8'));
    $this->assertNotEmpty($headers['Date']);

    // body is replaced by the text parts that were sent (without attachments)
    $body = json_decode($message['body'], TRUE);
    $this->assertCount(2, $body);
    $this->assertEquals(['text/plain', 'text/html'], array_map(fn($part) => strtok($part['headers']['Content-Type'], ';'), $body));
    $texts = implode("\n", array_column($body, 'text'));
    $this->assertStringContainsString('Hello customer', $texts);
    $this->assertStringContainsString('<p>Hello <b>customer</b></p>', $texts);
  }

  public static function invalidDraftProvider(): array {
    return [
      'empty subject' => [['subject' => ''], NULL, 3003],
      'subject only prefix' => [['subject' => 'Re: '], NULL, 3003],
      'empty body' => [['body' => '[]'], NULL, 3005],
      'body without html' => [['body' => json_encode(['text' => 'Only text'])], NULL, 3005],
      'no parties' => [[], [], 3006],
      'no from' => [[], [['to', 'customer@example.org', NULL]], 3007],
      'no to' => [[], [['from', 'agent@example.com', NULL], ['cc', 'customer@example.org', NULL]], 3008],
    ];
  }

  /**
   * @dataProvider invalidDraftProvider
   */
  public function testValidation(array $messageValues, ?array $parties, int $expectedCode): void {
    $draft = $this->createDraft($messageValues, $parties);
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionCode($expectedCode);
    $this->send($draft['id']);
  }

  public function testUnknownMessage(): void {
    $this->expectExceptionMessage('MailutilsMessage 999999 not found');
    $this->send(999999);
  }

  public function testOnlyDraftsCanBeSent(): void {
    $draft = $this->createDraft([], NULL, 'Completed');
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionCode(3001);
    $this->send($draft['id']);
  }

}
