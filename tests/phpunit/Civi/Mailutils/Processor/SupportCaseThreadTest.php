<?php

namespace Civi\Mailutils\Processor;

use Civi\Api4;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test thread to support case matching
 *
 * @group headless
 */
class SupportCaseThreadTest extends MailutilsTestCase {

  private $contactId;
  private $caseId;
  private $threadId;

  public function setUp(): void {
    parent::setUp();

    Api4\CaseType::create(FALSE)
      ->addValue('name', 'thread_test')
      ->addValue('title', 'Thread Test')
      ->addValue('definition', [])
      ->execute();

    $this->contactId = Api4\Contact::create(FALSE)
      ->addValue('first_name', 'Thread')
      ->addValue('last_name', 'Contact')
      ->execute()
      ->first()['id'];

    $this->caseId = Api4\CiviCase::create(FALSE)
      ->addValue('case_type_id:name', 'thread_test')
      ->addValue('contact_id', [$this->contactId])
      ->addValue('creator_id', $this->contactId)
      ->addValue('status_id:name', 'Open')
      ->execute()
      ->first()['id'];

    $activityId = Api4\Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Inbound Email')
      ->addValue('source_contact_id', $this->contactId)
      ->addValue('subject', 'Thread test')
      ->addValue('case_id', $this->caseId)
      ->execute()
      ->first()['id'];

    $this->threadId = Api4\MailutilsThread::create(FALSE)
      ->execute()
      ->first()['id'];

    Api4\MailutilsMessage::create(FALSE)
      ->addValue('activity_id', $activityId)
      ->addValue('mailutils_thread_id', $this->threadId)
      ->addValue('subject', 'Thread test')
      ->addValue('message_id', bin2hex(random_bytes(8)))
      ->addValue('headers', '{}')
      ->addValue('body', '{}')
      ->execute();
  }

  private function getSupportCaseForThread() {
    return (new \ReflectionMethod(SupportCase::class, 'getSupportCaseForThread'))
      ->invoke(NULL, $this->threadId);
  }

  public function testMatchesCase(): void {
    $this->assertEquals($this->caseId, $this->getSupportCaseForThread());
  }

  public function testIgnoresTrashedCase(): void {
    Api4\CiviCase::update(FALSE)
      ->addWhere('id', '=', $this->caseId)
      ->addValue('is_deleted', TRUE)
      ->execute();

    $this->assertEmpty($this->getSupportCaseForThread());
  }

  public function testIgnoresCaseWithTrashedClient(): void {
    Api4\Contact::delete(FALSE)
      ->addWhere('id', '=', $this->contactId)
      ->execute();

    $this->assertEmpty($this->getSupportCaseForThread());
  }

}
