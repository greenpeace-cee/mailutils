<?php

namespace Civi\Mailutils;

use Civi\Api4\Email;
use Civi\Api4\LocationType;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test the hook listeners mailutils registers with core
 *
 * @group headless
 */
class ListenerTest extends MailutilsTestCase {

  /**
   * Test that email location type is set according to the
   * mailutils_default_location_type_id setting
   *
   * Relies on core calling hook_civicrm_emailProcessorContact before creating
   * new contacts, and hook_civicrm_pre for the new Email.
   */
  public function testEmailLocationType(): void {
    $defaultLocationTypeId = LocationType::get(FALSE)
      ->addSelect('id')
      ->addWhere('is_default', '=', TRUE)
      ->execute()
      ->single()['id'];
    $otherLocationTypeId = LocationType::get(FALSE)
      ->addSelect('id')
      ->addWhere('is_default', '=', FALSE)
      ->addWhere('is_active', '=', TRUE)
      ->setLimit(1)
      ->execute()
      ->single()['id'];
    $mailbox = $this->createMailbox();

    $this->assertEquals(
      0,
      $this->countEmail('new.sender@example.org'),
      'email should not exist before processing messages'
    );

    $mailbox->receive(EmailBuilder::create()->from('new.sender@example.org'));
    $this->assertEquals(
      1,
      $this->countEmail('new.sender@example.org', $defaultLocationTypeId),
      'new email should be created with default location_type_id when mailutils_default_location_type_id is not set'
    );

    Email::delete(FALSE)
      ->addWhere('email', '=', 'new.sender@example.org')
      ->execute();

    // set a default mailutils location type
    \Civi::settings()->set('mailutils_default_location_type_id', (string) $otherLocationTypeId);
    $mailbox->receive(EmailBuilder::create()->from('new.sender@example.org'));
    $this->assertEquals(
      1,
      $this->countEmail('new.sender@example.org', $otherLocationTypeId),
      'new email should be created with mailutils_default_location_type_id'
    );

    // change location type back to the default
    Email::update(FALSE)
      ->addWhere('email', '=', 'new.sender@example.org')
      ->addValue('location_type_id', $defaultLocationTypeId)
      ->execute();

    $mailbox->receive(EmailBuilder::create()->from('new.sender@example.org'));
    $this->assertEquals(
      1,
      $this->countEmail('new.sender@example.org', $defaultLocationTypeId),
      'existing email should keep its location_type_id even if mailutils_default_location_type_id is set'
    );

    $this->createContact('manual@example.org');
    $this->assertEquals(
      0,
      $this->countEmail('manual@example.org', $otherLocationTypeId),
      'emails created outside of inbound processing should not be affected'
    );
  }

  /**
   * Test that the API wrapper truncates subjects of Inbound Email activities
   * created via API3 (which is what core's EmailProcessor uses)
   */
  public function testActivityApiWrapperTruncatesInboundEmailSubject(): void {
    $contactId = $this->createContact('api.wrapper@example.org');
    $subject = str_repeat('Ab<', 100);
    $activity = civicrm_api3('Activity', 'create', [
      'activity_type_id' => 'Inbound Email',
      'subject' => $subject,
      'source_contact_id' => $contactId,
    ]);
    $stored = civicrm_api3('Activity', 'getvalue', ['id' => $activity['id'], 'return' => 'subject']);
    $this->assertLessThanOrEqual(255, mb_strlen($stored));
    $this->assertStringEndsWith('…', $stored);
  }

  /**
   * Test that the API wrapper leaves other activity types alone
   */
  public function testActivityApiWrapperIgnoresOtherTypes(): void {
    $contactId = $this->createContact('api.wrapper@example.org');
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('maxlength of 255');
    // without truncation, the too-long subject is rejected by core
    civicrm_api3('Activity', 'create', [
      'activity_type_id' => 'Meeting',
      'subject' => str_repeat('x', 300),
      'source_contact_id' => $contactId,
    ]);
  }

  private function countEmail(string $email, ?int $locationTypeId = NULL): int {
    $result = Email::get(FALSE)
      ->selectRowCount()
      ->addWhere('email', '=', $email);
    if (!is_null($locationTypeId)) {
      $result->addWhere('location_type_id', '=', $locationTypeId);
    }
    return $result->execute()->count();
  }

}
