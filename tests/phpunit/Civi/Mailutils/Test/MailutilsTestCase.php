<?php

namespace Civi\Mailutils\Test;

use Civi\Test;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * Base class for headless mailutils tests.
 *
 * All tests share one environment so the extension is installed only once per
 * run: CiviCase, mailutils (and its requirement casetools) plus every optional
 * extension listed in OPTIONAL_EXTENSIONS that is present on disk.
 *
 * Tests for interactions with an optional extension call requireExtension(),
 * which skips the test when that extension is not installed. CI makes the
 * optional extensions available via the `dependencies` input of the test
 * workflow; a second CI job runs without them.
 *
 * @group headless
 */
abstract class MailutilsTestCase extends TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  /**
   * Extensions mailutils integrates with, but does not require.
   *
   * - supportcase: support case creation for inbound mail, consumer of
   *   mailutils APIs (drafts, sending, templates)
   * - de.systopia.sqltasks: post-processing of inbound mail via SQL Tasks
   * - de.systopia.fastactivity: email rendering in the fastactivity view form
   */
  public const OPTIONAL_EXTENSIONS = [
    'supportcase',
    'de.systopia.sqltasks',
    'de.systopia.fastactivity',
  ];

  public function setUpHeadless() {
    return Test::headless()
      // install() does not resolve requirements from info.xml:
      // casetools is required by mailutils, ckeditor4 by supportcase
      ->install(['civi_case', 'at.greenpeace.casetools', 'ckeditor4'])
      ->installMe(__DIR__)
      ->install(self::getAvailableOptionalExtensions())
      ->apply();
  }

  /**
   * Optional extensions that are present in the extension directories.
   *
   * Set MAILUTILS_TEST_WITHOUT_OPTIONAL_EXTENSIONS=1 to test without them.
   */
  private static function getAvailableOptionalExtensions(): array {
    if (getenv('MAILUTILS_TEST_WITHOUT_OPTIONAL_EXTENSIONS')) {
      return [];
    }
    $container = \CRM_Extension_System::singleton()->getFullContainer();
    $available = [];
    foreach (self::OPTIONAL_EXTENSIONS as $key) {
      try {
        $container->getPath($key);
        $available[] = $key;
      }
      catch (\CRM_Extension_Exception_MissingException $e) {
        // not available, tests using it will be skipped
      }
    }
    return $available;
  }

  private static function isExtensionInstalled(string $key): bool {
    return \CRM_Extension_System::singleton()->getManager()->getStatus($key) === \CRM_Extension_Manager::STATUS_INSTALLED;
  }

  /**
   * Skip the current test unless the given extension is installed.
   */
  protected function requireExtension(string $key): void {
    if (!self::isExtensionInstalled($key)) {
      $this->markTestSkipped("Requires extension {$key}, which is not available");
    }
  }

  /**
   * @var \Civi\Mailutils\Test\Mailbox[]
   */
  private array $mailboxes = [];

  private ?LogCapture $logCapture = NULL;

  protected function setUp(): void {
    parent::setUp();
    // Never send real emails. civibuild defines this for test environments,
    // but don't rely on it.
    if (!defined('CIVICRM_MAIL_LOG')) {
      define('CIVICRM_MAIL_LOG', '/dev/null');
    }
  }

  /**
   * Capture Civi::log() messages until the end of the test
   */
  protected function captureLog(): LogCapture {
    $this->logCapture = LogCapture::start();
    return $this->logCapture;
  }

  /**
   * Create a local mail account (with mailutils settings) for this test
   *
   * @see \Civi\Mailutils\Test\Mailbox::__construct()
   */
  protected function createMailbox(array $mailSettings = [], ?array $mailutilsSettings = []): Mailbox {
    $mailbox = new Mailbox($mailSettings, $mailutilsSettings);
    $this->mailboxes[] = $mailbox;
    return $mailbox;
  }

  protected function tearDown(): void {
    foreach ($this->mailboxes as $mailbox) {
      $mailbox->cleanup();
    }
    $this->mailboxes = [];
    if ($this->logCapture) {
      $this->logCapture->stop();
      $this->logCapture = NULL;
    }
    // Civi\Test\FormWrapper leaves URL parameters behind, which leak into
    // forms of later tests (e.g. a stale "id")
    $_GET = $_POST = $_REQUEST = [];
    parent::tearDown();
  }

  /**
   * Get a MailutilsMessage (with activity fields) by Message-ID
   */
  protected function getMessage(string $messageId): ?array {
    return \Civi\Api4\MailutilsMessage::get(FALSE)
      ->addSelect('*', 'activity_id.*', 'activity_id.medium_id:name', 'activity_id.status_id:name')
      ->addWhere('message_id', '=', $messageId)
      ->execute()
      ->first();
  }

  /**
   * Get the parties of a MailutilsMessage, keyed by party type
   */
  protected function getParties(int $mailutilsMessageId): array {
    $parties = \Civi\Api4\MailutilsMessageParty::get(FALSE)
      ->addSelect('*', 'party_type_id:name')
      ->addWhere('mailutils_message_id', '=', $mailutilsMessageId)
      ->addOrderBy('id')
      ->execute();
    $result = [];
    foreach ($parties as $party) {
      $result[$party['party_type_id:name']][] = $party;
    }
    return $result;
  }

  /**
   * Create an individual with a primary email address
   */
  protected function createContact(string $email, array $values = []): int {
    return \Civi\Api4\Contact::create(FALSE)
      ->setValues($values + [
        'contact_type' => 'Individual',
        'first_name' => 'Test',
        'last_name' => 'Contact',
      ])
      ->addChain('email', \Civi\Api4\Email::create(FALSE)
        ->addValue('contact_id', '$id')
        ->addValue('email', $email)
        ->addValue('is_primary', TRUE)
        ->addValue('location_type_id', \CRM_Core_BAO_LocationType::getDefault()->id)
      )
      ->execute()
      ->single()['id'];
  }

}
