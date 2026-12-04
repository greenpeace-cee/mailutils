<?php

namespace Civi\Mailutils\Utils;

use Civi\Api4\MailutilsMessage;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\FakeImapTransport;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test IMAP message operations (MailutilsMessage.copyMessage and
 * MailutilsMessage.deletePermanently, API4 and API3)
 *
 * Uses a fake IMAP transport injected into EmailImap. Contract tests make
 * sure core's mail store and ezcMail still provide what EmailImap relies on.
 *
 * @group headless
 */
class ImapTest extends MailutilsTestCase {

  private FakeImapTransport $transport;

  private array $message;

  private string $rawEmail;

  public function setUp(): void {
    parent::setUp();
    $mailbox = $this->createMailbox();
    $email = EmailBuilder::create()->subject('IMAP test');
    $this->rawEmail = $email->build();
    $mailbox->receive($email);
    $this->message = $this->getMessage($email->getMessageId());

    $other = EmailBuilder::create()->build();
    $this->transport = new FakeImapTransport([
      'INBOX' => [1 => $other, 2 => $this->rawEmail],
      'INBOX.Archive' => [],
    ]);
    $this->injectTransport($this->message['mail_setting_id'], $this->transport);
  }

  public function tearDown(): void {
    \Closure::bind(static function () {
      static::$instances = [];
    }, NULL, EmailImapBase::class)();
    parent::tearDown();
  }

  /**
   * Register an EmailImap instance using the given transport, bypassing the
   * IMAP connection established in the (private) constructor
   */
  private function injectTransport(int $mailSettingId, FakeImapTransport $transport): void {
    $imap = (new \ReflectionClass(EmailImap::class))->newInstanceWithoutConstructor();
    \Closure::bind(function () use ($transport) {
      $this->connection = (object) ['_transport' => $transport];
      $this->availableFolders = $transport->listMailboxes();
    }, $imap, EmailImapBase::class)();
    \Closure::bind(static function () use ($mailSettingId, $imap) {
      static::$instances[$mailSettingId] = $imap;
    }, NULL, EmailImapBase::class)();
  }

  public function testCopyMessage(): void {
    $result = MailutilsMessage::copyMessage(FALSE)
      ->setSourceFolder('INBOX')
      ->setDestinationFolder('INBOX.Archive')
      ->addWhere('id', '=', $this->message['id'])
      ->execute()
      ->single();

    $this->assertEquals('success', $result['status']);
    $this->assertEquals($this->message['message_id'], $result['message_id']);
    $this->assertEquals([$this->rawEmail], $this->transport->folders['INBOX.Archive']);
    $this->assertContains(['selectMailbox', 'INBOX'], $this->transport->calls);
    $this->assertContains(['searchMailbox', 'HEADER Message-ID "' . $this->message['message_id'] . '"'], $this->transport->calls);
    $this->assertContains(['copyMessages', 2, 'INBOX.Archive'], $this->transport->calls);
  }

  public function testCopyMessageApi3(): void {
    civicrm_api3('MailutilsMessage', 'copy_message', [
      'id' => $this->message['id'],
      'source_folder' => 'INBOX',
      'destination_folder' => 'INBOX.Archive',
    ]);
    $this->assertEquals([$this->rawEmail], $this->transport->folders['INBOX.Archive']);
  }

  public function testCopyMessageFailure(): void {
    $this->transport->failOperations = TRUE;
    $this->expectExceptionMessage("Error while copying message {$this->message['message_id']} to INBOX.Archive");
    MailutilsMessage::copyMessage(FALSE)
      ->setSourceFolder('INBOX')
      ->setDestinationFolder('INBOX.Archive')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
  }

  public function testDeletePermanently(): void {
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
    $this->assertContains(['delete', 2], $this->transport->calls);
    $this->assertEquals(['expunge'], end($this->transport->calls));
  }

  public function testDeletePermanentlyApi3(): void {
    civicrm_api3('MailutilsMessage', 'delete_permanently', [
      'id' => $this->message['id'],
      'folder' => 'INBOX',
    ]);
    $this->assertContains(['delete', 2], $this->transport->calls);
  }

  public function testDeletePermanentlyFailure(): void {
    $this->transport->failOperations = TRUE;
    $this->expectExceptionMessage("Error while deleting message {$this->message['message_id']}");
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
  }

  public function testUnknownFolder(): void {
    $this->expectExceptionMessage("The folder doesn't exist");
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX.Missing')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
  }

  public function testMessageNotFound(): void {
    $this->transport->folders['INBOX'] = [1 => EmailBuilder::create()->build()];
    $this->expectExceptionMessage('Cannot found any email by message id:' . $this->message['message_id']);
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
  }

  public function testDuplicateMessage(): void {
    $this->transport->folders['INBOX'][3] = $this->rawEmail;
    $this->expectExceptionMessage('Found more than one email with the same message id.');
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
  }

  /**
   * Messages are only deleted if the fetched message has the expected
   * Message-ID, even if the IMAP search returned it
   */
  public function testDoubleCheckFailure(): void {
    $other = EmailBuilder::create()->header('X-Mentions', '<' . $this->message['message_id'] . '>')->build();
    $this->transport->folders['INBOX'] = [1 => $other];
    try {
      MailutilsMessage::deletePermanently(FALSE)
        ->setFolder('INBOX')
        ->addWhere('id', '=', $this->message['id'])
        ->execute();
      $this->fail('Expected double check to fail');
    }
    catch (\Exception $e) {
      $this->assertStringContainsString('Double check is failed!', $e->getMessage());
    }
    $this->assertNotContains('delete', array_column($this->transport->calls, 0));
  }

  /**
   * Contract with core: EmailImap uses the mail store's public $_transport
   */
  public function testCoreMailStoreExposesTransport(): void {
    $property = new \ReflectionProperty(\CRM_Mailing_MailStore::class, '_transport');
    $this->assertTrue($property->isPublic());
    $this->assertTrue(method_exists(\CRM_Mailing_MailStore::class, 'getStore'));
    $this->assertTrue(is_subclass_of(\CRM_Mailing_MailStore_Imap::class, \CRM_Mailing_MailStore::class));
  }

  /**
   * Contract with ezcMail: the IMAP transport provides the methods EmailImap
   * uses, compatible with FakeImapTransport
   */
  public function testEzcImapTransportMethods(): void {
    $methods = [
      'listMailboxes' => 0,
      'selectMailbox' => 1,
      'searchMailbox' => 0,
      'fetchByMessageNr' => 1,
      'copyMessages' => 2,
      'delete' => 1,
      'expunge' => 0,
    ];
    foreach ($methods as $method => $requiredParams) {
      $reflection = new \ReflectionMethod(\ezcMailImapTransport::class, $method);
      $this->assertTrue($reflection->isPublic(), "ezcMailImapTransport::{$method} should be public");
      $this->assertEquals($requiredParams, $reflection->getNumberOfRequiredParameters(), "ezcMailImapTransport::{$method} signature changed");
    }
    $this->assertTrue(method_exists(\ezcMailImapSet::class, 'getMessageNumbers'));
  }

}
