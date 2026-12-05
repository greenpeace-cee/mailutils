<?php

namespace Civi\Mailutils\Integration;

use Civi\Api4;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\Mailbox;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test creation of support cases for inbound mail (support_case_category_id)
 *
 * Covers the integration with supportcase (case type, category custom field)
 * and casetools (Case.create with track_status_change).
 *
 * @group headless
 */
class SupportCaseProcessingTest extends MailutilsTestCase {

  private Mailbox $mailbox;

  private int $categoryId;

  public function setUp(): void {
    parent::setUp();
    $this->requireExtension('supportcase');
    // inbound mail is processed by a scheduled job, which runs as a user;
    // supportcase drafts are created by a logged-in agent
    \CRM_Core_Session::singleton()->set('userID', $this->createContact('agent@example.com'));
    $this->categoryId = \CRM_Core_PseudoConstant::getKey(
      'CRM_Mailutils_BAO_MailutilsSetting',
      'support_case_category_id',
      'without_category'
    );
    $this->mailbox = $this->createMailbox([], ['support_case_category_id' => $this->categoryId]);
  }

  private function receive(EmailBuilder $email): array {
    $this->mailbox->receive($email);
    $message = $this->getMessage($email->getMessageId());
    $this->assertNotNull($message);
    $caseIds = Api4\CaseActivity::get(FALSE)
      ->addSelect('case_id')
      ->addWhere('activity_id', '=', $message['activity_id'])
      ->execute()
      ->column('case_id');
    $this->assertCount(1, $caseIds, 'Inbound email should be filed on exactly one case');
    return ['message' => $message, 'case' => $this->getCase($caseIds[0])];
  }

  private function getCase(int $caseId): array {
    return Api4\CiviCase::get(FALSE)
      ->addSelect('*', 'case_type_id:name', 'status_id:name', 'support_case_details.category')
      ->addWhere('id', '=', $caseId)
      ->execute()
      ->single();
  }

  public function testNewThreadCreatesSupportCase(): void {
    $email = EmailBuilder::create()
      ->from('"Customer" <customer@example.org>')
      ->subject('I need help');
    $result = $this->receive($email);
    $case = $result['case'];

    $this->assertEquals('support_case', $case['case_type_id:name']);
    $this->assertEquals('I need help', $case['subject']);
    $this->assertEquals('Open', $case['status_id:name']);
    // Case.create (API3) applies medium_id to the "Open Case" activity
    $openCase = Api4\Activity::get(FALSE)
      ->addSelect('medium_id:name')
      ->addJoin('CaseActivity AS case_activity', 'INNER', ['case_activity.activity_id', '=', 'id'])
      ->addWhere('case_activity.case_id', '=', $case['id'])
      ->addWhere('activity_type_id:name', '=', 'Open Case')
      ->execute()
      ->single();
    $this->assertEquals('email', $openCase['medium_id:name']);
    $this->assertEquals($this->categoryId, $case['support_case_details.category']);
    $this->assertEquals($result['message']['activity_id.activity_date_time'], $case['start_date']);
    $senderId = Api4\Email::get(FALSE)
      ->addWhere('email', '=', 'customer@example.org')
      ->execute()
      ->single()['contact_id'];
    $clientIds = Api4\CaseContact::get(FALSE)
      ->addWhere('case_id', '=', $case['id'])
      ->execute()
      ->column('contact_id');
    $this->assertEquals([$senderId], $clientIds, 'Sender should be the case client');
  }

  public function testLongSubjectIsShortenedForCase(): void {
    $result = $this->receive(EmailBuilder::create()->subject(str_repeat('Help me <please> ', 20)));
    $this->assertEquals(128, mb_strlen(str_replace(['<', '>'], ['&lt;', '&gt;'], $result['case']['subject'])));
    $this->assertStringEndsWith('…', $result['case']['subject']);
  }

  /**
   * Test that a reply re-opens a closed case and that casetools records the
   * status change
   */
  public function testReplyReopensClosedCase(): void {
    $original = EmailBuilder::create()->from('customer@example.org')->subject('I need help');
    $caseId = $this->receive($original)['case']['id'];
    Api4\CiviCase::update(FALSE)
      ->addWhere('id', '=', $caseId)
      ->addValue('status_id:name', 'Closed')
      ->execute();

    $reply = EmailBuilder::create()
      ->from('customer@example.org')
      ->subject('Re: I need help')
      ->inReplyTo($original->getMessageId());
    $case = $this->receive($reply)['case'];

    $this->assertEquals($caseId, $case['id']);
    $this->assertEquals('Open', $case['status_id:name']);
    $statusChanges = Api4\Activity::get(FALSE)
      ->addSelect('subject')
      ->addJoin('CaseActivity AS case_activity', 'INNER', ['case_activity.activity_id', '=', 'id'])
      ->addWhere('case_activity.case_id', '=', $caseId)
      ->addWhere('activity_type_id:name', '=', 'Change Case Status')
      ->execute();
    $this->assertCount(1, $statusChanges, 'casetools should record the status change');
    $this->assertEquals('Case status changed from Resolved to Ongoing', $statusChanges->first()['subject']);
  }

  /**
   * Core files activities with "[case #<id>]" in the subject on that case
   * itself; mailutils must not try to file them again
   */
  public function testReplyReferencingCaseInSubject(): void {
    $original = EmailBuilder::create()->from('customer@example.org')->subject('I need help');
    $caseId = $this->receive($original)['case']['id'];
    $log = $this->captureLog();

    $reply = EmailBuilder::create()
      ->from('customer@example.org')
      ->subject("Re: I need help [case #{$caseId}]")
      ->inReplyTo($original->getMessageId());
    $this->assertEquals($caseId, $this->receive($reply)['case']['id']);
    $this->assertEquals([], $log->getMessages('error'));
  }

  /**
   * Test supportcase's reply feature, which is built on mailutils: a draft
   * MailutilsMessage in the same thread, sent via MailutilsMessage.send
   */
  public function testSupportcaseReply(): void {
    // supportcase sends from the contact that has the mailbox's from address
    $mailboxAddress = Api4\SiteEmailAddress::get(FALSE)
      ->addWhere('is_default', '=', TRUE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->execute()
      ->single()['email'];
    $this->createContact($mailboxAddress);

    $inbound = EmailBuilder::create()
      ->from('"Customer" <customer@example.org>')
      ->to('support@example.com')
      ->subject('I need help');
    $received = $this->receive($inbound);

    $draft = civicrm_api3('SupportcaseDraftEmail', 'create', [
      'case_id' => $received['case']['id'],
      'mode' => 'reply',
      'from_activity_id' => $received['message']['activity_id'],
    ])['values'];

    $draftMessage = Api4\MailutilsMessage::get(FALSE)
      ->addSelect('*', 'activity_id.status_id:name')
      ->addWhere('id', '=', $draft['mailutils_message_id'])
      ->execute()
      ->single();
    // supportcase switches to mailutils' "Draft" status only for sending
    $this->assertEquals('supportcase_draft_email', $draftMessage['activity_id.status_id:name']);
    $this->assertEquals($received['message']['mailutils_thread_id'], $draftMessage['mailutils_thread_id'], 'Reply should be in the same thread');
    $this->assertEquals($inbound->getMessageId(), $draftMessage['in_reply_to']);
    $this->assertEquals($this->mailbox->mailSettingId, $draftMessage['mail_setting_id']);
    $this->assertEquals('Re: I need help', $draftMessage['subject']);
    $this->assertEquals('I need help', $draftMessage['subject_normalized']);

    $parties = $this->getParties($draftMessage['id']);
    $this->assertEquals(['customer@example.org'], array_column($parties['to'], 'email'));
    $this->assertEquals([strtolower($mailboxAddress)], array_map('strtolower', array_column($parties['from'], 'email')), 'Replies are sent from the address of the mailbox');

    civicrm_api3('SupportcaseDraftEmail', 'send', [
      'mailutils_message_id' => $draftMessage['id'],
    ]);

    $this->assertEquals('Completed', $this->getMessage($draftMessage['message_id'])['activity_id.status_id:name']);
  }

}
