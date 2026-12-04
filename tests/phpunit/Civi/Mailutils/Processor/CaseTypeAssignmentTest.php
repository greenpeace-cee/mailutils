<?php

namespace Civi\Mailutils\Processor;

use Civi\Api4;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\Mailbox;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test filing of inbound email on existing cases of a configured case type
 * (advanced_config.case_type)
 *
 * @group headless
 */
class CaseTypeAssignmentTest extends MailutilsTestCase {

  private const CONTACT_EMAIL = 'vip.contact@example.org';

  private Mailbox $mailbox;

  private int $contactId;

  public function setUp(): void {
    parent::setUp();

    // Ignore email addresses matching *@example.com during processing
    Api4\Setting::set(FALSE)
      ->addValue('mailutils_case_assignment_email_blacklist', ['*@example.com'])
      ->execute();

    foreach (['vip' => 'VIP', 'other' => 'Other'] as $name => $title) {
      Api4\CaseType::create(FALSE)
        ->addValue('name', $name)
        ->addValue('title', $title)
        ->addValue('definition', [])
        ->execute();
    }

    $this->contactId = $this->createContact(self::CONTACT_EMAIL, ['first_name' => 'Vip']);

    $this->mailbox = $this->createMailbox([], [
      'advanced_config' => ['case_type' => 'vip'],
    ]);
  }

  private function createCase(string $caseType = 'vip', ?int $contactId = NULL): int {
    $contactId ??= $this->contactId;
    return Api4\CiviCase::create(FALSE)
      ->addValue('case_type_id:name', $caseType)
      ->addValue('contact_id', [$contactId])
      ->addValue('creator_id', $contactId)
      ->addValue('status_id:name', 'Open')
      ->execute()
      ->single()['id'];
  }

  /**
   * @return array case IDs the message was filed on and its target contact IDs
   */
  private function receive(EmailBuilder $email): array {
    $this->mailbox->receive($email);
    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message);
    $caseIds = Api4\CaseActivity::get(FALSE)
      ->addSelect('case_id')
      ->addWhere('activity_id', '=', $message['activity_id'])
      ->execute()
      ->column('case_id');
    $targets = Api4\Activity::get(FALSE)
      ->addSelect('target_contact_id')
      ->addWhere('id', '=', $message['activity_id'])
      ->execute()
      ->single()['target_contact_id'];
    return [$caseIds, $targets];
  }

  private function email(): EmailBuilder {
    return EmailBuilder::create()->from('agent@example.com')->to('vip@example.com');
  }

  public static function contactReferenceProvider(): array {
    return [
      'party' => [fn(EmailBuilder $email) => $email->cc(self::CONTACT_EMAIL)],
      'address in subject' => [fn(EmailBuilder $email) => $email->subject('Message about <' . self::CONTACT_EMAIL . '>')],
      'no subject' => [fn(EmailBuilder $email) => $email->cc(self::CONTACT_EMAIL)->header('Subject', NULL)],
      // core files the activity on the case itself
      'case referenced in subject' => [fn(EmailBuilder $email, int $caseId) => $email->cc(self::CONTACT_EMAIL)->subject("Re: Question [case #{$caseId}]")],
    ];
  }

  /**
   * Test that a message referring to the contact is filed on its case and the
   * contact becomes the only activity target
   *
   * @dataProvider contactReferenceProvider
   */
  public function testLinkEmailToCase(callable $referToContact): void {
    $caseId = $this->createCase();
    [$caseIds, $targets] = $this->receive($referToContact($this->email(), $caseId));
    $this->assertEquals([$caseId], $caseIds);
    $this->assertEquals([$this->contactId], $targets);
  }

  public static function noMatchProvider(): array {
    return [
      'no case' => [[]],
      'multiple cases' => [['vip', 'vip']],
      'other case type' => [['other']],
    ];
  }

  /**
   * Test that messages are only filed if there is exactly one matching case
   *
   * @dataProvider noMatchProvider
   */
  public function testNotLinkedWithoutSingleMatch(array $caseTypes): void {
    foreach ($caseTypes as $caseType) {
      $this->createCase($caseType);
    }
    [$caseIds] = $this->receive($this->email()->cc(self::CONTACT_EMAIL));
    $this->assertEquals([], $caseIds);
  }

  /**
   * Test that blacklisted addresses are not used to find cases
   */
  public function testBlacklistedAddressesAreIgnored(): void {
    $this->createCase('vip', $this->createContact('agent@example.com'));
    $caseId = $this->createCase();
    [$caseIds] = $this->receive($this->email()->cc(self::CONTACT_EMAIL));
    $this->assertEquals([$caseId], $caseIds, 'The case of the blacklisted sender should not count as a match');

    // without blacklist, both cases match and the email is not filed at all
    Api4\Setting::set(FALSE)
      ->addValue('mailutils_case_assignment_email_blacklist', [])
      ->execute();
    [$caseIds] = $this->receive($this->email()->cc(self::CONTACT_EMAIL));
    $this->assertEquals([], $caseIds);
  }

  public static function trashedEntityProvider(): array {
    return [['CiviCase'], ['Contact']];
  }

  /**
   * @dataProvider trashedEntityProvider
   */
  public function testIgnoreTrashedCaseOrClient(string $trashedEntity): void {
    $caseId = $this->createCase();
    if ($trashedEntity == 'CiviCase') {
      Api4\CiviCase::update(FALSE)
        ->addWhere('id', '=', $caseId)
        ->addValue('is_deleted', TRUE)
        ->execute();
    }
    else {
      Api4\Contact::delete(FALSE)
        ->addWhere('id', '=', $this->contactId)
        ->execute();
    }

    // refer to the contact via subject: core does not match trashed contacts
    // when it attaches parties to the activity
    [$caseIds] = $this->receive($this->email()->subject('Message about <' . self::CONTACT_EMAIL . '>'));
    $this->assertEquals([], $caseIds);
  }

}
