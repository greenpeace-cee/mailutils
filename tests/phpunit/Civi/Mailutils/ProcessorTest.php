<?php

namespace Civi\Mailutils;

use Civi\Api4\Activity;
use Civi\Api4\MailutilsMessage;

/**
 * Test processing and (meta)data storage of inbound email messages
 *
 * @group headless
 */
class ProcessorTest extends BaseTest {

  /**
   * Whether hook_civicrm_post should throw when a MailutilsMessage is created
   *
   * @var bool
   */
  private $failMessageProcessing = FALSE;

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

  /**
   * Test that an exception during mailutils processing does not cause
   * CRM_Utils_Mail_EmailProcessor to create a second (empty) activity
   */
  public function testProcessingFailureDoesNotDuplicateActivity() {
    $this->failMessageProcessing = TRUE;
    $this->processEmailFiles(['sample.txt']);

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
  }

  /**
   * Test that inbound messages are processed and stored
   */
  public function testInboundMessage() {
    copy(
      self::FIXTURE_PATH . '/maildir_template/sample.txt',
      self::FIXTURE_PATH . '/maildir/sample.txt'
    );

    $this->callAPISuccess('job', 'fetch_activities');

    $activity = Activity::get(FALSE)
      ->addSelect('id', 'details', 'medium_id:name')
      ->addWhere('subject', '=', self::FIXTURE_SUBJECT)
      ->execute()
      ->first();

    $this->assertNotNull($activity, 'Should create activity for inbound email');
    $this->assertEquals('email', $activity['medium_id:name']);

    $this->assertStringContainsString(
      'Message body',
      $activity['details'],
      'Activity should have details with message body'
    );

    $mailutilsMessages = MailutilsMessage::get()
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute();

    $this->assertEquals(1, $mailutilsMessages->count());

    $message = $mailutilsMessages->first();

    // TODO: in_reply_to
    $this->assertEquals(self::FIXTURE_SUBJECT, $message['subject']);
    $this->assertEquals('Sample message', $message['subject_normalized']);
    $this->assertEquals('abc.def.fhi@example.com', $message['message_id']);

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
   * Test that inbound messages are threaded correctly
   */
  public function testThread() {
    copy(self::FIXTURE_PATH . '/maildir_template/sample.txt', self::FIXTURE_PATH . '/maildir/sample.txt');
    $this->callAPISuccess('job', 'fetch_activities');
    $threads = \Civi\Api4\MailutilsThread::get()
      ->addJoin('MailutilsMessage AS mailutils_message', 'INNER', ['id', '=', 'mailutils_message.mailutils_thread_id'])
      ->addWhere('mailutils_message.subject', '=', self::FIXTURE_SUBJECT)
      ->execute();
    $this->assertEquals(1, $threads->count());
    $thread = $threads->first();
    // TODO: fetch response and test that it's added to the same thread
  }

  /**
   * Test that involved parties of inbound messages are stored
   */
  public function testMessageParties() {
    copy(self::FIXTURE_PATH . '/maildir_template/sample.txt', self::FIXTURE_PATH . '/maildir/sample.txt');
    $this->callAPISuccess('job', 'fetch_activities');
    $parties = \Civi\Api4\MailutilsMessageParty::get()
      ->addWhere('mailutils_message_id.subject', '=', self::FIXTURE_SUBJECT)
      ->setLimit(25)
      ->execute();
    $this->assertEquals(2, $parties->count(), 'Should have two involved parties');
    // test that From is extracted
    $from = \Civi\Api4\MailutilsMessageParty::get()
      ->addWhere('mailutils_message_id.subject', '=', self::FIXTURE_SUBJECT)
      ->addWhere('party_type_id:name', '=', 'from')
      ->execute()
      ->first();
    $this->assertEquals('my@example.com', $from['email']);
    // Test that To is extracted
    $to = \Civi\Api4\MailutilsMessageParty::get()
      ->addWhere('mailutils_message_id.subject', '=', self::FIXTURE_SUBJECT)
      ->addWhere('party_type_id:name', '=', 'to')
      ->execute()
      ->first();
    $this->assertEquals('b.2.1.aaaaaaaaaaaaaaaa@example.com', $to['email']);
    // TODO: test contact_id
    // TODO: test CC, BCC
  }

  /**
   * Test that long subjects are truncated
   */
  public function testLongSubject() {
    copy(self::FIXTURE_PATH . '/maildir_template/sample_long_subject.txt', self::FIXTURE_PATH . '/maildir/sample_long_subject.txt');
    $this->callAPISuccess('job', 'fetch_activities');
    $activity = $this->callAPISuccess('Activity', 'get', [
      'subject' => 'Re: Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipis…',
    ]);
    $this->assertEquals(
      1,
      $activity['count'],
      'Should create activity for inbound email'
    );
    $activity = reset($activity['values']);
    $this->assertStringContainsString(
      'Message body',
      $activity['details'],
      'Activity should have details with message body'
    );
    $mailutilsMessages = MailutilsMessage::get()
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute();
    $this->assertEquals(1, $mailutilsMessages->count());
    $message = $mailutilsMessages->first();
    $this->assertEquals('Re: Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adip...', $message['subject']);
    $this->assertEquals('Sample message with a very very long subject that exceeds 255 characters . Lorem ipsum dolor sitLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipiscing eliLorem ipsum dolor sit amet, consectetur adipisci...', $message['subject_normalized']);
  }

}
