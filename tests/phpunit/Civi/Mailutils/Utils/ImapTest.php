<?php

namespace Civi\Mailutils\Utils;

use Civi\Api4\MailutilsMessage;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\FakeImapTransport;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test IMAP message operations (MailutilsMessage.copyMessage and
 * MailutilsMessage.deletePermanently)
 *
 * Uses a fake IMAP transport, provided via hook_civicrm_alterMailStore.
 * Contract tests make sure core's mail store and ezcMail still provide what
 * EmailImap relies on.
 *
 * @group headless
 */
class ImapTest extends MailutilsTestCase {

  private ?FakeImapTransport $transport = NULL;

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
  }

  public function tearDown(): void {
    \Closure::bind(static function () {
      static::$instances = [];
    }, NULL, EmailImapBase::class)();
    parent::tearDown();
  }

  /**
   * Make core's mail store factory return a store using the fake transport
   */
  public function hook_civicrm_alterMailStore(&$mailSettings) {
    if (!$this->transport || $mailSettings['id'] != $this->message['mail_setting_id']) {
      return;
    }
    $store = new class($this->transport) extends \CRM_Mailing_MailStore {

      public function __construct($transport) {
        $this->_transport = $transport;
      }

    };
    $mailSettings['factory'] = fn() => $store;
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

  public function testDeletePermanently(): void {
    MailutilsMessage::deletePermanently(FALSE)
      ->setFolder('INBOX')
      ->addWhere('id', '=', $this->message['id'])
      ->execute();
    $this->assertContains(['delete', 2], $this->transport->calls);
    $this->assertEquals(['expunge'], end($this->transport->calls));
  }

  public static function failureProvider(): array {
    return [
      'copy fails' => ['copy', 'INBOX', 'fail', 'Error while copying message {message_id} to INBOX.Archive', FALSE],
      'delete fails' => ['delete', 'INBOX', 'fail', 'Error while deleting message {message_id}', TRUE],
      'unknown folder' => ['delete', 'INBOX.Missing', NULL, "The folder doesn't exist", FALSE],
      'message not found' => ['delete', 'INBOX', 'missing', 'Cannot found any email by message id:{message_id}', FALSE],
      'duplicate message' => ['delete', 'INBOX', 'duplicate', 'Found more than one email with the same message id.', FALSE],
      // only delete if the fetched message has the expected Message-ID, even
      // if the IMAP search returned it
      'double check' => ['delete', 'INBOX', 'mentioned', 'Double check is failed!', FALSE],
    ];
  }

  /**
   * Errors are returned in the result: batch actions don't throw for
   * individual records
   *
   * @dataProvider failureProvider
   */
  public function testFailure(string $action, string $folder, ?string $mailbox, string $expectedError, bool $expectDeleteCall): void {
    switch ($mailbox) {
      case 'fail':
        $this->transport->failOperations = TRUE;
        break;

      case 'missing':
        $this->transport->folders['INBOX'] = [1 => EmailBuilder::create()->build()];
        break;

      case 'duplicate':
        $this->transport->folders['INBOX'][3] = $this->rawEmail;
        break;

      case 'mentioned':
        $this->transport->folders['INBOX'] = [
          1 => EmailBuilder::create()->header('X-Mentions', '<' . $this->message['message_id'] . '>')->build(),
        ];
        break;
    }
    $request = $action === 'copy'
      ? MailutilsMessage::copyMessage(FALSE)->setSourceFolder($folder)->setDestinationFolder('INBOX.Archive')
      : MailutilsMessage::deletePermanently(FALSE)->setFolder($folder);
    $result = $request->addWhere('id', '=', $this->message['id'])->execute();

    $this->assertCount(0, $result);
    $errors = array_map(fn($error) => $error->getMessage(), $result->getErrors());
    $this->assertCount(1, $errors);
    $this->assertStringContainsString(str_replace('{message_id}', $this->message['message_id'], $expectedError), $errors[0]);
    $this->assertEquals($expectDeleteCall, in_array('delete', array_column($this->transport->calls, 0)));
  }

  /**
   * Contract with core: EmailImap reads the transport from the mail store's
   * (protected) $_transport property
   */
  public function testCoreMailStoreHasTransport(): void {
    $this->assertTrue(property_exists(\CRM_Mailing_MailStore::class, '_transport'));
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
