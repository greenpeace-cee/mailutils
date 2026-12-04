<?php

namespace Civi\Mailutils;

use Civi\Api4\Activity;
use Civi\Api4\MailutilsMessage;
use Civi\Api4\MailutilsThread;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\Mailbox;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test assignment of messages to threads
 *
 * @see \CRM_Mailutils_BAO_MailutilsThread::resolveThreadByMessage()
 * @group headless
 */
class ThreadTest extends MailutilsTestCase {

  private Mailbox $mailbox;

  public function setUp(): void {
    parent::setUp();
    $this->mailbox = $this->createMailbox();
  }

  private function receive(EmailBuilder $email): array {
    $this->mailbox->receive($email);
    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message, 'Message should have been processed');
    return $message;
  }

  public static function threadingProvider(): array {
    // [second message: from, subject, In-Reply-To original?, extra headers],
    // process second message first?, expect same thread?
    return [
      'reply' => [['agent@example.com', 'Re: Question', TRUE, []], FALSE, TRUE],
      // messages may be processed out of order
      'original after reply' => [['agent@example.com', 'AW: Question', TRUE, []], TRUE, TRUE],
      // current behaviour: In-Reply-To only counts if the normalized subject matches
      'reply with other subject' => [['agent@example.com', 'Something else', TRUE, []], FALSE, FALSE],
      // auto-replies (e.g. out of office) often change the subject
      'auto-reply with other subject' => [['agent@example.com', 'Out of office', TRUE, ['Auto-Submitted' => 'auto-replied']], FALSE, TRUE],
      'same sender and subject' => [['customer@example.org', 'Fwd: Question', FALSE, []], FALSE, TRUE],
      'same sender and subject, within 30 days' => [['customer@example.org', 'Question', FALSE, ['Date' => 'Thu, 17 Jan 2019 10:01:07 +0100']], FALSE, TRUE],
      'same sender and subject, after 30 days' => [['customer@example.org', 'Question', FALSE, ['Date' => 'Sat, 19 Jan 2019 10:01:07 +0100']], FALSE, FALSE],
      'same sender and subject, more than 30 days earlier' => [['customer@example.org', 'Question', FALSE, ['Date' => 'Mon, 19 Nov 2018 09:01:07 +0100']], TRUE, FALSE],
      'other sender, same subject' => [['someone.else@example.org', 'Question', FALSE, []], FALSE, FALSE],
    ];
  }

  /**
   * @dataProvider threadingProvider
   */
  public function testThreading(array $second, bool $secondFirst, bool $expectSameThread): void {
    [$from, $subject, $isReply, $headers] = $second;
    $original = EmailBuilder::create()->from('customer@example.org')->subject('Question');
    $secondEmail = EmailBuilder::create()->from($from)->subject($subject);
    if ($isReply) {
      $secondEmail->inReplyTo($original->getMessageId());
    }
    foreach ($headers as $name => $value) {
      $secondEmail->header($name, $value);
    }

    $order = $secondFirst ? [$secondEmail, $original] : [$original, $secondEmail];
    $threadIds = array_map(fn($email) => $this->receive($email)['mailutils_thread_id'], $order);

    if ($expectSameThread) {
      $this->assertEquals($threadIds[0], $threadIds[1]);
    }
    else {
      $this->assertNotEquals($threadIds[0], $threadIds[1]);
    }
    if ($isReply) {
      $this->assertEquals($original->getMessageId(), $this->getMessage($secondEmail->getMessageId())['in_reply_to']);
    }
  }

  /**
   * Messages without subject are never threaded by sender
   */
  public function testSameSenderWithoutSubject(): void {
    $first = EmailBuilder::create()->from('customer@example.org')->subject('Re:');
    $second = EmailBuilder::create()->from('customer@example.org')->header('Subject', NULL);
    $this->assertNotEquals(
      $this->receive($first)['mailutils_thread_id'],
      $this->receive($second)['mailutils_thread_id']
    );
  }

  /**
   * Values used in the thread lookup query must be escaped
   */
  public function testSpecialCharacters(): void {
    $subject = 'It\'s "quoted" \\ and; -- odd';
    $messageId = "quote'id\\x@mailutils.test";
    $original = EmailBuilder::create()->from("o'brien@example.org")->subject($subject)->messageId($messageId);
    $reply = EmailBuilder::create()->from('agent@example.com')->subject("Re: {$subject}")->inReplyTo($messageId);

    // reverse In-Reply-To lookup first, then In-Reply-To
    $threadId = $this->receive($reply)['mailutils_thread_id'];
    $this->assertEquals($threadId, $this->receive($original)['mailutils_thread_id']);
  }

  /**
   * Test MailutilsMessage.create outside of inbound processing (as used by
   * supportcase for drafts)
   */
  public function testCreateMessageViaApi(): void {
    $activityId = $this->createActivity();
    $existingThreadId = MailutilsThread::create(FALSE)->execute()->single()['id'];

    $withThread = $this->createMessage($activityId, [
      'mailutils_thread_id' => $existingThreadId,
      'subject' => 'Re: Draft subject',
    ]);
    $this->assertEquals($existingThreadId, $withThread['mailutils_thread_id']);
    $this->assertEquals('Draft subject', $withThread['subject_normalized'], 'subject_normalized should be derived from subject');

    $withoutThread = $this->createMessage($activityId, ['subject' => 'Unrelated draft']);
    $this->assertNotEmpty($withoutThread['mailutils_thread_id'], 'A thread should be created if none is given');
    $this->assertNotEquals($existingThreadId, $withoutThread['mailutils_thread_id']);

    // updates don't move messages to other threads
    MailutilsMessage::update(FALSE)
      ->addWhere('id', '=', $withThread['id'])
      ->addValue('subject', 'Unrelated draft')
      ->execute();
    $updated = MailutilsMessage::get(FALSE)->addWhere('id', '=', $withThread['id'])->execute()->single();
    $this->assertEquals($existingThreadId, $updated['mailutils_thread_id']);

    // drafts (e.g. supportcase "new email") may not have a subject yet
    $withoutSubject = $this->createMessage($activityId, []);
    $this->assertNotEmpty($withoutSubject['mailutils_thread_id']);
  }

  private function createMessage(int $activityId, array $values): array {
    return MailutilsMessage::create(FALSE)
      ->setValues($values + [
        'activity_id' => $activityId,
        'message_id' => bin2hex(random_bytes(8)) . '@mailutils.test',
        'headers' => '{}',
        'body' => '{}',
      ])
      ->execute()
      ->single();
  }

  private function createActivity(): int {
    return Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Email')
      ->addValue('source_contact_id', $this->createContact('drafter@example.org'))
      ->addValue('subject', 'Draft')
      ->execute()
      ->single()['id'];
  }

}
