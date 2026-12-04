<?php

namespace Civi\Mailutils;

use Civi\Api4\Activity;
use Civi\Api4\ActivityContact;
use Civi\Api4\Email;
use Civi\Api4\MailutilsMessage;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\Mailbox;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test processing and (meta)data storage of inbound email messages
 *
 * Covers the integration with core's inbound email pipeline
 * (CRM_Utils_Mail_EmailProcessor, hook_civicrm_emailProcessor) and ezcMail's
 * parser.
 *
 * @group headless
 */
class ProcessorTest extends MailutilsTestCase {

  const FIXTURE_SUBJECT = 'Re: Sample message';

  const FIXTURE_PATH = __DIR__ . '/../../../fixtures/mail';

  /**
   * Whether hook_civicrm_post should throw when a MailutilsMessage is created
   *
   * @var bool
   */
  private bool $failMessageProcessing = FALSE;

  public function tearDown(): void {
    $this->failMessageProcessing = FALSE;
    parent::tearDown();
  }

  /**
   * Simulate an error during mailutils processing
   */
  public function hook_civicrm_post($op, $objectName, $objectId, &$objectRef) {
    if ($this->failMessageProcessing && $op == 'create' && $objectName == 'MailutilsMessage') {
      throw new \RuntimeException('Simulated failure during mailutils processing');
    }
  }

  private function fixture(string $name): string {
    return file_get_contents(self::FIXTURE_PATH . '/' . $name);
  }

  /**
   * Test that an exception during mailutils processing does not cause
   * CRM_Utils_Mail_EmailProcessor to create a second (empty) activity
   */
  public function testProcessingFailureDoesNotDuplicateActivity(): void {
    $this->failMessageProcessing = TRUE;
    $log = $this->captureLog();
    $this->createMailbox()->receive($this->fixture('sample.txt'));

    $activities = Activity::get(FALSE)
      ->addSelect('id', 'details')
      ->addWhere('subject', '=', self::FIXTURE_SUBJECT)
      ->execute();

    $this->assertEquals(1, $activities->count(), 'Should create exactly one activity if processing fails');
    $this->assertStringContainsString(
      'Message body',
      $activities->first()['details'],
      'Activity should be the original one, including the message body'
    );
    $errors = $log->getMessages('error');
    $this->assertCount(1, $errors);
    $this->assertStringContainsString("Error processing mailutils activity {$activities->first()['id']}", $errors[0]);
    $this->assertStringContainsString('Simulated failure during mailutils processing', $errors[0]);
  }

  /**
   * Test that inbound messages are processed and stored
   */
  public function testInboundMessage(): void {
    $mailbox = $this->createMailbox();
    $mailbox->receive($this->fixture('sample.txt'));

    $activity = Activity::get(FALSE)
      ->addSelect('id', 'details', 'medium_id:name', 'activity_date_time')
      ->addWhere('subject', '=', self::FIXTURE_SUBJECT)
      ->execute()
      ->single();

    $this->assertEquals('email', $activity['medium_id:name']);
    $this->assertStringContainsString(
      'Message body',
      $activity['details'],
      'Activity should have details with message body'
    );
    // activity date is taken from the Date header, including seconds
    $this->assertEquals(
      date('Y-m-d H:i:s', strtotime('Wed, 19 Dec 2018 10:01:07 +0100')),
      $activity['activity_date_time']
    );

    $message = MailutilsMessage::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute()
      ->single();

    $this->assertEquals(self::FIXTURE_SUBJECT, $message['subject']);
    $this->assertEquals('Sample message', $message['subject_normalized']);
    $this->assertEquals('abc.def.fhi@example.com', $message['message_id']);
    $this->assertEquals('', $message['in_reply_to']);
    $this->assertEquals($mailbox->mailSettingId, $message['mail_setting_id']);
    $this->assertNotEmpty($message['mailutils_thread_id']);

    $this->assertEquals(
      '{"Delivered-To":["my@example.com"],"Received":["by 10.2.13.84 with SMTP id 1234567890;        Wed, 19 Dec 2018 10:01:11 +0100 (CET)"],"Return-Path":"<>","From":"my@example.com","To":"b.2.1.aaaaaaaaaaaaaaaa@example.com","Subject":"=?UTF-8?Q?Re:_Sample_message?=","Message-ID":"<abc.def.fhi@example.com>","Date":"Wed, 19 Dec 2018 10:01:07 +0100","MIME-Version":["1.0"],"Content-Type":"text\/plain; charset=utf-8; format=flowed","Content-Language":["en-US"],"Content-Transfer-Encoding":"8bit"}',
      $message['headers']
    );

    $this->assertEquals(
      '[{"headers":{"Content-Type":"text\/plain; charset=utf-8; format=flowed","Content-Transfer-Encoding":"8bit"},"text":"Message body"}]',
      $message['body']
    );
  }

  /**
   * Test that the account a message was received on is recorded, also for
   * accounts without mailutils settings
   *
   * Relies on core passing mailSettingId to hook_civicrm_emailProcessor
   */
  public function testMailSettingIdWithMultipleAccounts(): void {
    $first = $this->createMailbox();
    $withoutSettings = $this->createMailbox([], NULL);
    $firstEmail = EmailBuilder::create();
    $secondEmail = EmailBuilder::create();
    $first->deliver($firstEmail);
    $withoutSettings->deliver($secondEmail);
    Mailbox::fetchAll();

    $this->assertEquals($first->mailSettingId, $this->getMessage($firstEmail->getMessageId())['mail_setting_id']);
    $this->assertEquals($withoutSettings->mailSettingId, $this->getMessage($secondEmail->getMessageId())['mail_setting_id']);
  }

  /**
   * Test that all involved parties of inbound messages are stored and linked
   * to the contacts core matched or created for the activity
   */
  public function testMessageParties(): void {
    $existingContactId = $this->createContact('cc.known@example.org');
    $email = EmailBuilder::create()
      ->from('"Sender Name" <sender@example.org>')
      ->to('Inbox <inbox@example.com>', 'second@example.com')
      ->cc('cc.known@example.org')
      ->bcc('hidden@example.com');
    $this->createMailbox()->receive($email);

    $message = $this->getMessage($email->getMessageId());
    $parties = $this->getParties($message['id']);

    $this->assertEquals(['from', 'to', 'cc', 'bcc'], array_keys($parties));
    $this->assertEquals('sender@example.org', $parties['from'][0]['email']);
    $this->assertEquals('Sender Name', $parties['from'][0]['name']);
    $this->assertEquals(['inbox@example.com', 'second@example.com'], array_column($parties['to'], 'email'));
    $this->assertEquals('Inbox', $parties['to'][0]['name']);
    $this->assertNull($parties['to'][1]['name'], 'Parties without a display name should have no name');
    $this->assertEquals('cc.known@example.org', $parties['cc'][0]['email']);
    $this->assertEquals('hidden@example.com', $parties['bcc'][0]['email']);

    // party contacts are the ones core attached to the activity
    $this->assertEquals($existingContactId, $parties['cc'][0]['contact_id']);
    $this->assertEquals(
      $this->getActivityContactIds($message['activity_id'], 'Activity Source'),
      [$parties['from'][0]['contact_id']]
    );
    $targetIds = $this->getActivityContactIds($message['activity_id'], 'Activity Targets');
    foreach (['to', 'cc', 'bcc'] as $type) {
      foreach ($parties[$type] as $party) {
        $this->assertContains($party['contact_id'], $targetIds, "{$type} party {$party['email']} should be an activity target");
        $this->assertEquals($party['email'], $this->getPrimaryEmail($party['contact_id']));
      }
    }
  }

  /**
   * Test that party names with invalid UTF-8 are dropped instead of failing
   *
   * Uses a known sender: core itself fails to create new contacts with such
   * names, in which case mailutils never sees the message.
   */
  public function testPartyWithInvalidUtf8Name(): void {
    $this->createContact('bad.name@example.org');
    $email = EmailBuilder::create()->from("\"Bad \xff\xfe Name\" <bad.name@example.org>");
    $this->createMailbox()->receive($email);

    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message);
    $from = $this->getParties($message['id'])['from'][0];
    $this->assertEquals('bad.name@example.org', $from['email']);
    $this->assertNull($from['name']);
  }

  /**
   * Test that a party that is not attached to the activity by core (here: CC
   * is not configured as activity target) is reported with the activity ID
   * instead of breaking email processing
   */
  public function testPartyWithoutActivityContact(): void {
    $log = $this->captureLog();
    $email = EmailBuilder::create()->cc('not.a.target@example.org');
    $this->createMailbox(['activity_targets' => 'to'])->receive($email);

    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message, 'The message is stored before parties are processed');
    $this->assertEquals(1, Activity::get(FALSE)->addWhere('id', '=', $message['activity_id'])->execute()->count());

    $errors = $log->getMessages('error');
    $this->assertCount(1, $errors);
    $this->assertStringContainsString(
      "Unable to determine party contact ID: partyType=cc, activityId={$message['activity_id']}, email=not.a.target@example.org",
      $errors[0]
    );
  }

  /**
   * Test that multipart messages store all text parts (plain and HTML), but no
   * attachments
   */
  public function testMultipartBody(): void {
    $email = EmailBuilder::create()
      ->text('Plain text body')
      ->html('<p>HTML body</p>')
      ->attach('notes.txt', 'Attachment content', 'text/plain')
      ->attach('image.png', 'not really a png', 'image/png');
    $this->createMailbox()->receive($email);

    $message = $this->getMessage($email->getMessageId());
    $body = json_decode($message['body'], TRUE);
    $this->assertCount(2, $body);
    $this->assertStringStartsWith('text/plain', $body[0]['headers']['Content-Type']);
    $this->assertEquals('Plain text body', trim($body[0]['text']));
    $this->assertStringStartsWith('text/html', $body[1]['headers']['Content-Type']);
    $this->assertEquals('<p>HTML body</p>', trim($body[1]['text']));

    // core stores attachments on the activity
    $attachments = civicrm_api3('Attachment', 'get', [
      'entity_table' => 'civicrm_activity',
      'entity_id' => $message['activity_id'],
    ]);
    $this->assertEqualsCanonicalizing(['image.png', 'notes.txt'], array_column($attachments['values'], 'name'));
  }

  /**
   * Test that HTML-only messages are stored
   */
  public function testHtmlOnlyBody(): void {
    $email = EmailBuilder::create()->text(NULL)->html('<p>Only <b>HTML</b></p>');
    $this->createMailbox()->receive($email);

    $body = json_decode($this->getMessage($email->getMessageId())['body'], TRUE);
    $this->assertCount(1, $body);
    $this->assertEquals('<p>Only <b>HTML</b></p>', trim($body[0]['text']));
  }

  /**
   * Test that encoded (non-ASCII) subjects are decoded and normalized
   */
  public function testEncodedSubject(): void {
    $email = EmailBuilder::create()->subject('AW: Grüße aus Wien 💌');
    $this->createMailbox()->receive($email);

    $message = $this->getMessage($email->getMessageId());
    $this->assertEquals('AW: Grüße aus Wien 💌', $message['subject']);
    $this->assertEquals('Grüße aus Wien 💌', $message['subject_normalized']);
    $this->assertEquals('AW: Grüße aus Wien 💌', $message['activity_id.subject']);
  }

  /**
   * Test that messages without a Date header are processed
   */
  public function testMissingDateHeader(): void {
    $email = EmailBuilder::create()->date(NULL);
    $this->createMailbox()->receive($email);
    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message);
    $this->assertEquals('email', $message['activity_id.medium_id:name']);
  }

  /**
   * Test that long subjects are truncated
   */
  public function testLongSubject(): void {
    $this->createMailbox()->receive($this->fixture('sample_long_subject.txt'));
    $activity = Activity::get(FALSE)
      ->addSelect('id', 'details')
      ->addWhere('subject', '=', 'Re: Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipis…')
      ->execute()
      ->single();
    $this->assertStringContainsString(
      'Message body',
      $activity['details'],
      'Activity should have details with message body'
    );
    $message = MailutilsMessage::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute()
      ->single();
    $this->assertEquals('Re: Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adip...', $message['subject']);
    $this->assertEquals('Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipisci...', $message['subject_normalized']);
  }

  private function getActivityContactIds(int $activityId, string $recordType): array {
    return ActivityContact::get(FALSE)
      ->addSelect('contact_id')
      ->addWhere('activity_id', '=', $activityId)
      ->addWhere('record_type_id:name', '=', $recordType)
      ->execute()
      ->column('contact_id');
  }

  private function getPrimaryEmail(int $contactId): ?string {
    return Email::get(FALSE)
      ->addSelect('email')
      ->addWhere('contact_id', '=', $contactId)
      ->addWhere('is_primary', '=', TRUE)
      ->execute()
      ->first()['email'] ?? NULL;
  }

}
